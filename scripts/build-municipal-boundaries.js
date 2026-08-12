#!/usr/bin/env node

const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const output = path.join(root, 'assets/data/mid-atlantic-municipalities.geojson');
const sources = [
  { state: 'PA', fips: '42', name: 'PennDOT', kind: 'pa', url: 'https://data.pa.gov/resource/23n7-cwjw.geojson?$limit=5000' },
  { state: 'VA', fips: '51', name: 'U.S. Census Bureau TIGERweb', kind: 'census', url: 'https://tigerweb.geo.census.gov/arcgis/rest/services/TIGERweb/tigerWMS_Current/MapServer/28/query?where=STATE%3D%2751%27&outFields=STATE%2CPLACE%2CNAME&returnGeometry=true&outSR=4326&f=geojson' },
  { state: 'WV', fips: '54', name: 'U.S. Census Bureau TIGERweb', kind: 'census', url: 'https://tigerweb.geo.census.gov/arcgis/rest/services/TIGERweb/tigerWMS_Current/MapServer/28/query?where=STATE%3D%2754%27&outFields=STATE%2CPLACE%2CNAME&returnGeometry=true&outSR=4326&f=geojson' },
  { state: 'DE', fips: '10', name: 'Delaware FirstMap', kind: 'de', url: 'https://enterprise.firstmap.delaware.gov/arcgis/rest/services/Boundaries/DE_Boundaries/FeatureServer/3/query?where=1%3D1&outFields=GEOID10%2CNAME%2CFIPS&returnGeometry=true&outSR=4326&f=geojson' },
];

async function fetchJson(url) {
  const response = await fetch(url);
  if (!response.ok) throw new Error(`${response.status} ${response.statusText}: ${url}`);
  return response.json();
}

function fields(source, properties) {
  if (source.kind === 'pa') return [properties.municipal_name || properties.fips_name, properties.class_of_munic || 'Municipality', properties.fips_code || properties.objectid];
  if (source.kind === 'de') return [properties.NAME, 'Municipality', properties.GEOID10 || properties.FIPS];
  const fullName = properties.NAME || '';
  const type = (fullName.match(/(?:city|town|village)$/i) || ['Municipality'])[0];
  return [fullName.replace(/\s+(?:city|town|village)$/i, ''), type[0].toUpperCase() + type.slice(1).toLowerCase(), properties.PLACE];
}

async function main() {
  const groups = await Promise.all(sources.map(async source => {
    const data = await fetchJson(source.url);
    return (data.features || []).filter(feature => feature.geometry).map(feature => {
      const [name, jurisdictionType, identifier] = fields(source, feature.properties || {});
      return { type: 'Feature', properties: { id: `${source.state}:${identifier}`, name, jurisdiction_type: jurisdictionType, state: source.state, state_fips: source.fips, source: source.name }, geometry: feature.geometry };
    });
  }));
  const features = groups.flat();
  fs.mkdirSync(path.dirname(output), { recursive: true });
  fs.writeFileSync(output, JSON.stringify({ type: 'FeatureCollection', name: 'Mid-Atlantic Municipal Boundaries', generated_at: new Date().toISOString(), features }));
  console.log(`Wrote ${features.length} municipal boundaries to ${output}`);
}

main().catch(error => { console.error(error); process.exitCode = 1; });
