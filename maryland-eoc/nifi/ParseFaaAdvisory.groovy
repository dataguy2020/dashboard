import org.apache.nifi.processor.io.StreamCallback
import java.nio.charset.StandardCharsets
import java.time.*
import java.time.format.DateTimeFormatter
import java.util.regex.Pattern

def ff = session.get(); if (!ff) return

def text = ''
session.read(ff, { input -> text = input.getText(StandardCharsets.UTF_8.name()) } as StreamCallback)

def one = { String regex ->
    def m = Pattern.compile(regex, Pattern.CASE_INSENSITIVE | Pattern.MULTILINE | Pattern.DOTALL).matcher(text)
    m.find() ? m.group(1).replaceAll(/\s+/, ' ').trim() : ''
}
def triplet = { String label ->
    def m = Pattern.compile("(?im)^\\s*${Pattern.quote(label)}\\s*:\\s*(\\d+)\\s*/\\s*(\\d+)\\s*/\\s*(\\d+)").matcher(text)
    m.find() ? [m.group(1),m.group(2),m.group(3)] : ['','','']
}

def period = one('^\\s*GROUND STOP PERIOD\\s*:\\s*([^\\r\\n]+)')
def facilities = one('^\\s*DEP FACILITIES INCLUDED\\s*:\\s*(.*?)(?=^\\s*(?:PREVIOUS TOTAL|NEW TOTAL|PROBABILITY OF EXTENSION|IMPACTING CONDITION|COMMENTS)\\s*:|\\z)')
def previous = triplet('PREVIOUS TOTAL, MAXIMUM, AVERAGE DELAYS')
def current = triplet('NEW TOTAL, MAXIMUM, AVERAGE DELAYS')
def probability = one('^\\s*PROBABILITY OF EXTENSION\\s*:\\s*([^\\r\\n]+)')
def condition = one('^\\s*IMPACTING CONDITION\\s*:\\s*([^\\r\\n]+)')
def comments = one('^\\s*COMMENTS\\s*:\\s*(.*?)(?=^\\s*[A-Z][A-Z ,/()]+\\s*:|\\z)')

def attrs = [
 'faa.ground_stop_period_raw': period,
 'faa.dep_facilities_included': facilities,
 'faa.previous_total_delay': previous[0], 'faa.previous_max_delay': previous[1], 'faa.previous_avg_delay': previous[2],
 'faa.new_total_delay': current[0], 'faa.new_max_delay': current[1], 'faa.new_avg_delay': current[2],
 'faa.probability_extension': probability,
 'faa.impacting_condition': condition,
 'faa.comments': comments,
 'faa.raw_advisory': text
]

// Parse DD/HHMMZ - DD/HHMMZ using the ingest year/month. The FAA day can
// roll into the adjacent month, so choose the candidate closest to now.
def parseZulu = { String token ->
    if (!token) return ''
    def m = (token =~ /(\d{2})\/(\d{2})(\d{2})Z/); if (!m.find()) return ''
    int day=m.group(1) as int, hour=m.group(2) as int, minute=m.group(3) as int
    def now=ZonedDateTime.now(ZoneOffset.UTC); def candidates=[]
    [-1,0,1].each { shift ->
        def ym=now.plusMonths(shift); try { candidates << ZonedDateTime.of(ym.year,ym.monthValue,day,hour,minute,0,0,ZoneOffset.UTC) } catch(Exception ignored){}
    }
    def best=candidates.min{ Math.abs(Duration.between(now,it).toMinutes()) }
    best ? best.format(DateTimeFormatter.ofPattern('yyyy-MM-dd HH:mm:ss')) : ''
}
def pm=(period =~ /(\d{2}\/\d{4}Z)\s*-\s*(\d{2}\/\d{4}Z)/)
if(pm.find()) { attrs['faa.ground_stop_start_utc']=parseZulu(pm.group(1)); attrs['faa.ground_stop_end_utc']=parseZulu(pm.group(2)) }
else { attrs['faa.ground_stop_start_utc']=''; attrs['faa.ground_stop_end_utc']='' }

ff=session.putAllAttributes(ff, attrs.collectEntries{k,v->[k, v?:'']})
session.transfer(ff, REL_SUCCESS)
