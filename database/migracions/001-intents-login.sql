-- Migracio 001 (Fase 7): taula d'intents fallits per limitar la forca bruta de manera persistent.
-- Nomes CREATE TABLE IF NOT EXISTS: es pot executar mes d'un cop i no toca cap dada existent.
-- Importar-la a phpMyAdmin (pestanya SQL) sobre la BBDD de produccio ABANS de desplegar la Fase 7.
-- "clau" es el SHA-256 de l'email, la IP o l'id de persona: no es desa cap dada personal en clar.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS intents_login (
    id_intent BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipus     ENUM('login_email','login_ip','contrasenya') NOT NULL,
    clau      CHAR(64)     NOT NULL,
    creat_a   DATETIME     NOT NULL,
    PRIMARY KEY (id_intent),
    KEY idx_intents_clau (tipus, clau, creat_a),
    KEY idx_intents_creat (creat_a)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
