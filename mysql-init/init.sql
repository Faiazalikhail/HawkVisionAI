CREATE TABLE sessions (
  id CHAR(36) PRIMARY KEY, -- UUID
  user_id INT NOT NULL DEFAULT 1, -- Defaulting user_id since we skip complex auth for this demo
  video_url VARCHAR(512),
  fps FLOAT,
  created_at DATETIME DEFAULT NOW(),
  status ENUM('queued', 'processing', 'done', 'failed') DEFAULT 'queued'
);

CREATE TABLE session_tracks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_id CHAR(36) NOT NULL,
  track_data JSON NOT NULL,
  computed_at DATETIME DEFAULT NOW(),
  FOREIGN KEY (session_id) REFERENCES sessions(id)
);
