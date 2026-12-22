-- PIU Jakarta Open: tabel database MySQL.
-- Opsional: api.php juga membuat tabel ini sendiri saat pertama kali dipakai.
-- Kalau mau dibuat manual, impor file ini lewat phpMyAdmin (tab Import).

CREATE TABLE IF NOT EXISTS piu_settings (
  k VARCHAR(40) NOT NULL PRIMARY KEY,          -- real, sim, judges, judgeHash, regOpen
  v LONGTEXT NOT NULL,                         -- isi dalam format JSON
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS piu_registrations (
  id VARCHAR(20) NOT NULL PRIMARY KEY,
  cat VARCHAR(60) NOT NULL,                    -- kategori
  tag VARCHAR(40) NOT NULL,                    -- nama/tag pemain atau nama tim
  cc CHAR(2) NOT NULL,                         -- kode negara (ID, JP, ...)
  size TINYINT NOT NULL DEFAULT 1,             -- jumlah pemain dalam satu pendaftaran
  full_name VARCHAR(80) NOT NULL,              -- pemain 1
  nick VARCHAR(20) NOT NULL,
  gender CHAR(1) NOT NULL,                     -- L / P
  dob DATE NOT NULL,
  email VARCHAR(120) NOT NULL,
  wa VARCHAR(30) NOT NULL,
  songs LONGTEXT NULL,                         -- lagu Freestyle / Old School (JSON)
  created_at DATETIME NOT NULL,
  KEY idx_cat (cat)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS piu_members (
  reg_id VARCHAR(20) NOT NULL,
  pos TINYINT NOT NULL,                        -- 1 = pemain 1, 2 = pemain 2, dst
  full_name VARCHAR(80) NOT NULL,
  nick VARCHAR(20) NOT NULL,
  gender CHAR(1) NOT NULL,
  dob DATE NOT NULL,
  email VARCHAR(120) NOT NULL,
  wa VARCHAR(30) NOT NULL,
  PRIMARY KEY (reg_id, pos),
  CONSTRAINT fk_member_reg FOREIGN KEY (reg_id) REFERENCES piu_registrations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS piu_judge_scores (
  session TINYINT NOT NULL,                    -- sesi Freestyle 1 / 2
  team VARCHAR(80) NOT NULL,
  judge VARCHAR(60) NOT NULL,
  dance TINYINT NOT NULL, performance TINYINT NOT NULL, apparel TINYINT NOT NULL,
  machine TINYINT NOT NULL, evaluation DECIMAL(4,1) NOT NULL, total DECIMAL(5,1) NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (session, team, judge)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS piu_online_scores (
  k VARCHAR(140) NOT NULL PRIMARY KEY,         -- "Kategori|Nama"
  cat VARCHAR(60) NOT NULL,
  player VARCHAR(80) NOT NULL,
  scores LONGTEXT NOT NULL,                    -- skor tiap babak (JSON)
  played TINYINT NOT NULL,
  total BIGINT NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
