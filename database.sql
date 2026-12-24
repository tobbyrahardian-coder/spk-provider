CREATE DATABASE IF NOT EXISTS spk_provider CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE spk_provider;

CREATE TABLE IF NOT EXISTS users (
 id INT AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(50) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 full_name VARCHAR(100) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS providers (
 id INT AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(10) NOT NULL UNIQUE,
 name VARCHAR(100) NOT NULL,
 service_type VARCHAR(100) DEFAULT 'Provider internet',
 description TEXT NULL,
 source_url VARCHAR(500) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS criteria (
 id INT AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(10) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 weight DECIMAL(8,4) NOT NULL DEFAULT 0,
 attribute ENUM('benefit','cost') NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS assessments (
 id INT AUTO_INCREMENT PRIMARY KEY,
 provider_id INT NOT NULL,
 criterion_id INT NOT NULL,
 score DECIMAL(14,4) NOT NULL,
 UNIQUE KEY unique_assessment (provider_id, criterion_id),
 FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE,
 FOREIGN KEY (criterion_id) REFERENCES criteria(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS calculation_history (
 id INT AUTO_INCREMENT PRIMARY KEY,
 calculated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 notes VARCHAR(255) NULL
);

INSERT IGNORE INTO users (username,password,full_name)
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator');

INSERT IGNORE INTO providers (code,name,service_type,description) VALUES
('A01','IndiHome','Provider internet','Data simulasi awal dari rancangan tampilan.'),
('A02','MyRepublic','Provider internet','Data simulasi awal dari rancangan tampilan.'),
('A03','ICONNET','Provider internet','Data simulasi awal dari rancangan tampilan.'),
('A04','Biznet','Provider internet','Data simulasi awal dari rancangan tampilan.');

INSERT IGNORE INTO criteria (code,name,weight,attribute) VALUES
('C1','Harga Layanan',0.25,'cost'),
('C2','Kualitas Layanan ISP',0.33,'benefit'),
('C3','Cakupan Jaringan ISP',0.35,'benefit'),
('C4','Fitur Tambahan ISP',0.07,'benefit');

-- Nilai berikut hanya data simulasi untuk menguji aplikasi, bukan data layanan aktual.
INSERT IGNORE INTO assessments (provider_id,criterion_id,score)
SELECT p.id,c.id,
 CASE p.code
  WHEN 'A01' THEN CASE c.code WHEN 'C1' THEN 25 WHEN 'C2' THEN 30 WHEN 'C3' THEN 45 WHEN 'C4' THEN 20 END
  WHEN 'A02' THEN CASE c.code WHEN 'C1' THEN 43 WHEN 'C2' THEN 45 WHEN 'C3' THEN 35 WHEN 'C4' THEN 50 END
  WHEN 'A03' THEN CASE c.code WHEN 'C1' THEN 35 WHEN 'C2' THEN 35 WHEN 'C3' THEN 40 WHEN 'C4' THEN 40 END
  WHEN 'A04' THEN CASE c.code WHEN 'C1' THEN 47 WHEN 'C2' THEN 40 WHEN 'C3' THEN 30 WHEN 'C4' THEN 40 END
 END
FROM providers p CROSS JOIN criteria c;
