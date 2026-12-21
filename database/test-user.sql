-- Usuari dedicat per als tests (nomes en local i CI; mai a produccio).
-- Pot crear/esborrar la BBDD ecotrade_test i res mes. Executa-ho com a root:
--   mysql -u root -p < database/test-user.sql
CREATE DATABASE IF NOT EXISTS ecotrade_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'ecotrade_test'@'localhost' IDENTIFIED BY 'ecotrade_test_pw';
CREATE USER IF NOT EXISTS 'ecotrade_test'@'127.0.0.1' IDENTIFIED BY 'ecotrade_test_pw';
GRANT ALL PRIVILEGES ON ecotrade_test.* TO 'ecotrade_test'@'localhost';
GRANT ALL PRIVILEGES ON ecotrade_test.* TO 'ecotrade_test'@'127.0.0.1';
FLUSH PRIVILEGES;
