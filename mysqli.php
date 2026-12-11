<?php

if (isset($_SERVER['REQUEST_URI']) && (strpos($_SERVER['REQUEST_URI'], basename(__FILE__)) !== false)) {
    http_response_code(403);
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$host = $port = $user = $password = $dbname = $charset = "";
try {
    $settings = parse_ini_file('/data/dbsettings/sadadasax.ini');
    $host = $settings["host"];
    $port = $settings["port"];
    $user = $settings["user"];
    $password = $settings["password"];
    $dbname = $settings["dbname"];
    $charset = $settings["charset"];
    $mysqli = new mysqli($host, $user, $password, $dbname, $port);
    $mysqli->set_charset($charset);
} catch (\mysqli_sql_exception $e) {
    throw new \mysqli_sql_exception($e->getMessage(), $e->getCode());
} finally {
    unset($host, $user, $password, $dbname, $port, $charset);
}

function prepared_query($mysqli, $sql, $params, $types = "")
{
    $types = $types ?: str_repeat("s", count($params));
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt;
}