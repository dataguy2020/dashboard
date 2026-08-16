ALTER TABLE operations_events
  ADD COLUMN incident_reference VARCHAR(120) NULL AFTER event_name,
  ADD COLUMN objectives TEXT NULL AFTER event_description;

CREATE TABLE IF NOT EXISTS operations_event_timeline (
  timeline_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT UNSIGNED NOT NULL,
  occurred_at DATETIME NOT NULL,
  category ENUM('DECLARATION','EOC','DECISION','PUBLIC_INFORMATION','RESTORATION','OBSERVATION','OTHER') NOT NULL DEFAULT 'OTHER',
  title VARCHAR(240) NOT NULL,
  details TEXT NULL,
  source_url VARCHAR(2048) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (timeline_id),
  KEY idx_operations_event_timeline_event_time (event_id, occurred_at),
  CONSTRAINT fk_operations_event_timeline_event
    FOREIGN KEY (event_id) REFERENCES operations_events(event_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
