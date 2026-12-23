<?php
// TEMPORAL: es borra en el commit seguent. Nomes versio de PHP i extensio pdo_mysql.
header('Content-Type: text/plain; charset=utf-8');
echo PHP_VERSION, ' pdo_mysql=', extension_loaded('pdo_mysql') ? 'si' : 'no';
