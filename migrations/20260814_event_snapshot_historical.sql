-- Allows clearly labeled, source-backed retrospective review snapshots.
ALTER TABLE operations_event_snapshots
  MODIFY trigger_type ENUM('START','MANUAL','AUTO','HISTORICAL') NOT NULL;
