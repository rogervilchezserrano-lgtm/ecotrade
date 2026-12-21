-- EcoTrade - Dades de prova (NOMES per a desenvolupament)
-- Contrasenyes de prova:  admin -> Admin-2026   |   resta de persones usuaries -> Usuari-2026
-- A produccio el compte admin tindra una contrasenya diferent.
--
-- Escenaris de la Fase I (persona: Laura Vila, estudiant en un pis compartit; laura@ecotrade.cat):
--   1. Laura demana el "Trepant percutor Bosch" (Eines) de Marc: el recurs 17 esta disponible.
--   2. Laura publica el seu "Trípode fotogràfic": Laura (id 3) encara no el te publicat.
-- Laura te 1 prestec actiu (la camera d'Aina), aixi que pot demanar el trepant (maxim 3 actius).
-- Jordi (id 6) es un compte desactivat per provar el login (403) i la reactivacio des d'admin.
-- Les dates dels prestecs son relatives a CURDATE() perque sempre hi hagi exemples actius i retardats.

SET NAMES utf8mb4;

INSERT INTO usuaris (id_usuari, nom, cognoms, email, password_hash, rol, actiu) VALUES
(1, 'Núria', 'Ferrer Costa',  'admin@ecotrade.cat', '$2y$10$CHTolXZuKBOjy2tN68qPi.K2hIGR17ErkCthV1Pm3hLj9Qif/FYJW', 'admin',  1),
(2, 'Marc',  'Soler Vidal',   'marc@ecotrade.cat',  '$2y$10$AOTvIIKxUz5VhsWQBCV1FeXwhAjIKYaQzQ4KblMZsmuyboAaSt92S', 'usuari', 1),
(3, 'Laura', 'Vila Puig',     'laura@ecotrade.cat',  '$2y$10$AOTvIIKxUz5VhsWQBCV1FeXwhAjIKYaQzQ4KblMZsmuyboAaSt92S', 'usuari', 1),
(4, 'Pau',   'Vidal Romeu',   'pau@ecotrade.cat',   '$2y$10$AOTvIIKxUz5VhsWQBCV1FeXwhAjIKYaQzQ4KblMZsmuyboAaSt92S', 'usuari', 1),
(5, 'Aina',  'Roca Martí',    'aina@ecotrade.cat',  '$2y$10$AOTvIIKxUz5VhsWQBCV1FeXwhAjIKYaQzQ4KblMZsmuyboAaSt92S', 'usuari', 1),
(6, 'Jordi', 'Pons Gil',      'jordi@ecotrade.cat', '$2y$10$AOTvIIKxUz5VhsWQBCV1FeXwhAjIKYaQzQ4KblMZsmuyboAaSt92S', 'usuari', 0);  -- compte desactivat (demo)

INSERT INTO categories (id_categoria, nom, descripcio) VALUES
(1, 'Eines',          'Eines de bricolatge i reparació'),
(2, 'Esports',        'Material esportiu i d''oci a l''aire lliure'),
(3, 'Electrònica',    'Càmeres, altaveus, projectors i altres aparells'),
(4, 'Llibres',        'Novel·la, assaig i guies pràctiques'),
(5, 'Jardineria',     'Eines i material per a l''hort i el jardí'),
(6, 'Cuina i llar',   'Estris de cuina i electrodomèstics petits');

INSERT INTO recursos (id_recurs, titol, descripcio, id_categoria, id_propietari, estat) VALUES
(1,  'Trepant sense fil',               'Trepant amb bateria de 18 V, dues bateries i maletí amb broques variades.',            1, 3, 'prestat'),
(2,  'Joc de claus fixes',              'Joc complet de claus fixes de 6 a 32 mm, en bon estat.',                               1, 2, 'disponible'),
(3,  'Escala d''alumini de 3 m',        'Escala plegable d''alumini, molt lleugera. Ideal per a pintar o arreglar petites coses.', 1, 2, 'disponible'),
(4,  'Bicicleta de muntanya',           'Bicicleta de talla M amb 21 velocitats. Inclou casc i cadenat.',                       2, 4, 'prestat'),
(5,  'Tenda de campanya per a 4 persones', 'Tenda impermeable de tres estacions, es munta en 10 minuts.',                       2, 3, 'disponible'),
(6,  'Raquetes de pàdel (2)',           'Dues raquetes de pàdel i un tub de pilotes gairebé noves.',                            2, 5, 'disponible'),
(7,  'Càmera rèflex amb objectiu',      'Càmera rèflex digital amb objectiu 18-55 mm, targeta de memòria i bossa.',             3, 5, 'prestat'),
(8,  'Projector portàtil',              'Projector LED petit, connexió HDMI. Ara mateix no el puc deixar.',                     3, 4, 'no_disponible'),
(9,  'Altaveu Bluetooth',               'Altaveu resistent a l''aigua, uns 12 hores d''autonomia.',                             3, 2, 'disponible'),
(10, 'Trilogia «El Senyor dels Anells»', 'Tres volums en català, edició de butxaca.',                                           4, 3, 'disponible'),
(11, 'Guia de plantes mediterrànies',   'Guia il·lustrada per identificar i cuidar plantes de clima mediterrani.',              4, 5, 'disponible'),
(12, 'Tallagespa elèctric',             'Tallagespa de 1.600 W amb cistell recollidor. Cable de 15 m.',                         5, 4, 'disponible'),
(13, 'Mànega i aspersor',               'Mànega de 25 m amb connectors i un aspersor giratori.',                                5, 2, 'disponible'),
(14, 'Olla a pressió de 6 L',           'Olla a pressió d''acer inoxidable, apta per a vitroceràmica i inducció.',              6, 3, 'disponible'),
(15, 'Batedora de mà',                  'Batedora de 600 W amb vas mesurador i accessori per muntar nata.',                     6, 5, 'disponible'),
(16, 'Projector antic',                 'Projector de diapositives retirat del catàleg (conservem l''historial).',              3, 4, 'baixa'),
(17, 'Trepant percutor Bosch',         'Trepant percutor Bosch de 750 W amb maletí i joc de broques per a paret i fusta. Escenari 1 de la Fase I.', 1, 2, 'disponible');

INSERT INTO prestecs (id_prestec, id_recurs, id_sollicitant, data_inici, data_retorn_prev, data_retorn_real, estat) VALUES
-- Actius
(1, 1, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY),  DATE_ADD(CURDATE(), INTERVAL 9 DAY),  NULL, 'actiu'),
(2, 4, 5, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY),  NULL, 'actiu'),   -- retardat
(3, 7, 3, DATE_SUB(CURDATE(), INTERVAL 2 DAY),  DATE_ADD(CURDATE(), INTERVAL 12 DAY), NULL, 'actiu'),
-- Retornats (historial)
(4, 3,  4, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 23 DAY), DATE_SUB(CURDATE(), INTERVAL 24 DAY), 'retornat'),
(5, 5,  2, DATE_SUB(CURDATE(), INTERVAL 60 DAY), DATE_SUB(CURDATE(), INTERVAL 50 DAY), DATE_SUB(CURDATE(), INTERVAL 51 DAY), 'retornat'),
(6, 12, 3, DATE_SUB(CURDATE(), INTERVAL 15 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'retornat'),
(7, 16, 5, DATE_SUB(CURDATE(), INTERVAL 90 DAY), DATE_SUB(CURDATE(), INTERVAL 80 DAY), DATE_SUB(CURDATE(), INTERVAL 80 DAY), 'retornat');
