-- Исходная структура базы (Кинотека 1.2). На уже работающей базе ничего не меняет.
CREATE TABLE IF NOT EXISTS collections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) COLLATE utf8mb4_bin NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS items (
  id VARCHAR(190) COLLATE utf8mb4_bin PRIMARY KEY,
  type ENUM('movie','series','mini') NOT NULL,
  title VARCHAR(255) NOT NULL,
  orig VARCHAR(255) NULL,
  year SMALLINT NULL,
  collection_id INT NULL,
  studio_id INT NULL,
  runtime SMALLINT NULL,
  description TEXT NULL,
  wiki VARCHAR(500) NULL,
  kp VARCHAR(20) NULL,
  imdb VARCHAR(20) NULL,
  wide TINYINT(1) NOT NULL DEFAULT 0,
  size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  files INT NOT NULL DEFAULT 0,
  episodes INT NULL,
  added DATE NULL,
  path TEXT NULL,
  file TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY (type), KEY (year), KEY (title),
  FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE SET NULL,
  FOREIGN KEY (studio_id) REFERENCES collections(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS posters (
  item_id VARCHAR(190) COLLATE utf8mb4_bin PRIMARY KEY,
  mime VARCHAR(40) NOT NULL DEFAULT 'image/jpeg',
  data MEDIUMBLOB NOT NULL,
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS genres (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) COLLATE utf8mb4_bin NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- source: main = жанры каталога (фильтр), wikidata = исходные жанры из Википедии (для поиска)
CREATE TABLE IF NOT EXISTS item_genres (
  item_id VARCHAR(190) COLLATE utf8mb4_bin NOT NULL,
  genre_id INT NOT NULL,
  source ENUM('main','wikidata') NOT NULL,
  pos TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (item_id, genre_id, source),
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
  FOREIGN KEY (genre_id) REFERENCES genres(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS people (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) COLLATE utf8mb4_bin NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS item_people (
  item_id VARCHAR(190) COLLATE utf8mb4_bin NOT NULL,
  person_id INT NOT NULL,
  role ENUM('director','actor') NOT NULL,
  pos TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (item_id, person_id, role),
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
  FOREIGN KEY (person_id) REFERENCES people(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS countries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) COLLATE utf8mb4_bin NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS item_countries (
  item_id VARCHAR(190) COLLATE utf8mb4_bin NOT NULL,
  country_id INT NOT NULL,
  pos TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (item_id, country_id),
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
  FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seasons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id VARCHAR(190) COLLATE utf8mb4_bin NOT NULL,
  pos SMALLINT NOT NULL,
  name VARCHAR(190) NOT NULL,
  KEY (item_id, pos),
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS episodes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  season_id INT NOT NULL,
  pos SMALLINT NOT NULL,
  num SMALLINT NULL,
  title VARCHAR(500) NOT NULL,
  path TEXT NOT NULL,
  size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  KEY (season_id, pos),
  FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS meta (
  k VARCHAR(64) PRIMARY KEY,
  v VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
