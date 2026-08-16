-- Event Capture storage for the Chesapeake Operations Dashboard.
-- This deliberately has no dependency on dashboard account/role tables.
CREATE TABLE IF NOT EXISTS operations_events (
  event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_name VARCHAR(160) NOT NULL,
  event_description TEXT NULL,
  status ENUM('ACTIVE','CLOSED') NOT NULL DEFAULT 'ACTIVE',
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id),
  KEY idx_operations_events_status_started (status, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS operations_event_snapshots (
  snapshot_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT UNSIGNED NOT NULL,
  captured_at DATETIME NOT NULL,
  trigger_type ENUM('START','MANUAL','AUTO') NOT NULL,
  summary_json JSON NOT NULL,
  payload_json JSON NOT NULL,
  PRIMARY KEY (snapshot_id),
  KEY idx_operations_event_snapshots_event_time (event_id, captured_at),
  CONSTRAINT fk_operations_event_snapshots_event
    FOREIGN KEY (event_id) REFERENCES operations_events(event_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
