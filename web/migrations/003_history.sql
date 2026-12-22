-- Общая история просмотра: одна запись на фильм (path пустой) или серию. pos и dur в секундах, seen — время unix
CREATE TABLE IF NOT EXISTS history (
  item_id VARCHAR(190) COLLATE utf8mb4_bin NOT NULL,
  path_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  path TEXT NOT NULL,
  pos INT UNSIGNED NOT NULL DEFAULT 0,
  dur INT UNSIGNED NOT NULL DEFAULT 0,
  done TINYINT(1) NOT NULL DEFAULT 0,
  seen INT UNSIGNED NOT NULL,
  PRIMARY KEY (item_id, path_key),
  KEY seen (seen),
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
