<?php
// Cargamos conexion.php para asegurar que la sesión está iniciada antes de destruirla
require_once 'conexion.php';

// Vaciamos los datos guardados en la sesión actual
$_SESSION = [];

// Destruimos la sesión en el servidor para cerrar el acceso
session_destroy();

// Volvemos a la pantalla de login y paramos la ejecución
header("Location: login.php");
exit();