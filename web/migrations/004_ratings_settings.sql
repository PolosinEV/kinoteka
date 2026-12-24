-- Настройки, которые вводятся в админке: ключи API. В резервную копию эта таблица не входит
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) PRIMARY KEY,
  v TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Рейтинги. rated_at — когда запрашивали Кинопоиск. tmdb — откуда взяты данные: movie/603/en, tmdb_at — когда
ALTER TABLE items
  ADD COLUMN kp_rating DECIMAL(3,1) NULL,
  ADD COLUMN imdb_rating DECIMAL(3,1) NULL,
  ADD COLUMN rated_at DATETIME NULL,
  ADD COLUMN tmdb VARCHAR(30) NULL,
  ADD COLUMN tmdb_at DATE NULL;
