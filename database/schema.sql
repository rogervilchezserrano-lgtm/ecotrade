-- EcoTrade - Esquema de la base de dades (Fase I corregida)
-- Motor InnoDB, utf8mb4. Sense CREATE DATABASE: la BBDD ja existeix (local o InfinityFree).
-- Politica d'eliminacio coherent: les persones usuaries NO s'esborren (actiu = 0),
-- tots els FK cap a usuaris/recursos/categories son RESTRICT.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS usuaris (
    id_usuari     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom           VARCHAR(60)  NOT NULL,
    cognoms       VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol           ENUM('usuari','admin') NOT NULL DEFAULT 'usuari',
    actiu         TINYINT(1)   NOT NULL DEFAULT 1,
    data_alta     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuari),
    UNIQUE KEY uq_usuaris_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    id_categoria INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom          VARCHAR(60)  NOT NULL,
    descripcio   VARCHAR(255) NULL,
    PRIMARY KEY (id_categoria),
    UNIQUE KEY uq_categories_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recursos (
    id_recurs       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    titol           VARCHAR(120) NOT NULL,
    descripcio      TEXT         NOT NULL,
    id_categoria    INT UNSIGNED NOT NULL,
    id_propietari   INT UNSIGNED NOT NULL,
    estat           ENUM('disponible','prestat','no_disponible','baixa') NOT NULL DEFAULT 'disponible',
    data_publicacio DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_recurs),
    KEY idx_recursos_categoria (id_categoria),
    KEY idx_recursos_propietari (id_propietari),
    KEY idx_recursos_estat (estat),
    CONSTRAINT fk_recursos_categoria  FOREIGN KEY (id_categoria)  REFERENCES categories (id_categoria) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_recursos_propietari FOREIGN KEY (id_propietari) REFERENCES usuaris (id_usuari)       ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prestecs (
    id_prestec       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_recurs        INT UNSIGNED NOT NULL,
    id_sollicitant   INT UNSIGNED NOT NULL,
    data_inici       DATE NOT NULL,
    data_retorn_prev DATE NOT NULL,
    data_retorn_real DATE NULL,
    estat            ENUM('actiu','retornat') NOT NULL DEFAULT 'actiu',
    PRIMARY KEY (id_prestec),
    KEY idx_prestecs_recurs_estat (id_recurs, estat),            -- teActiu / trobarActiuDelRecurs
    KEY idx_prestecs_sollicitant_estat (id_sollicitant, estat),  -- comptarActius (regla 9) i llistat per sol·licitant
    KEY idx_prestecs_estat (estat),
    CONSTRAINT fk_prestecs_recurs      FOREIGN KEY (id_recurs)      REFERENCES recursos (id_recurs)  ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_prestecs_sollicitant FOREIGN KEY (id_sollicitant) REFERENCES usuaris (id_usuari)   ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT ck_prestecs_dates CHECK (data_retorn_prev >= data_inici)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Intents fallits (login i contrasenya del perfil): limit persistent. Mateixa definicio que database/migracions/001-intents-login.sql.
CREATE TABLE IF NOT EXISTS intents_login (
    id_intent BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipus     ENUM('login_email','login_ip','contrasenya') NOT NULL,
    clau      CHAR(64)     NOT NULL,
    creat_a   DATETIME     NOT NULL,
    PRIMARY KEY (id_intent),
    KEY idx_intents_clau (tipus, clau, creat_a),
    KEY idx_intents_creat (creat_a)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L'estat "retardat" no es guarda: es calcula (estat = 'actiu' AND data_retorn_prev < avui, amb "avui" com a parametre).
