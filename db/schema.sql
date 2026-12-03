CREATE TABLE IF NOT EXISTS selections (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  event_key TEXT NOT NULL,
  child_name TEXT NOT NULL,
  photo_filename TEXT NOT NULL,
  quantity INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL,
  UNIQUE(event_key, child_name, photo_filename)
);

CREATE INDEX IF NOT EXISTS idx_selections_event_key ON selections(event_key);
CREATE INDEX IF NOT EXISTS idx_selections_child_name ON selections(child_name);
CREATE INDEX IF NOT EXISTS idx_selections_photo_filename ON selections(photo_filename);
