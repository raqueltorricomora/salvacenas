<?php
// Bloqueamos el acceso a la cookie de sesión desde JS y activamos modo estricto para evitar líos con IDs de sesión
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);

// Arrancamos la sesión solo si aún no está abierta (evita avisos si ya se inició antes)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Datos de conexión a la BD local (usamos 127.0.0.1 y puerto 3307 porque en mi XAMPP MySQL corre ahí)
$host = '127.0.0.1';
$port = '3307';
$dbname = 'salvacenas_db';
$username = 'root';
$password = '';

try {
    // Conectamos con PDO y utf8mb4 para que no fallen tildes ni caracteres raros
    $conexion = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );
    // Hacemos que PDO lance excepciones si falla alguna consulta en vez de quedarse callado
    $conexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    // Cortamos ejecución con mensaje genérico para no mostrar detalles técnicos ni rutas
    die("Error de conexión segura con la base de datos.");
}
?>