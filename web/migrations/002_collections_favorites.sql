-- Дополнительные коллекции карточки (первая по-прежнему в items.collection_id) и общее избранное
CREATE TABLE IF NOT EXISTS item_collections (
  item_id VARCHAR(190) COLLATE utf8mb4_bin NOT NULL,
  collection_id INT NOT NULL,
  pos SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (item_id, collection_id),
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
  FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS favorites (
  item_id VARCHAR(190) COLLATE utf8mb4_bin PRIMARY KEY,
  added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
