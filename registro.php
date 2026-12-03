<?php
// Conexión a la base de datos y arranque de sesión
require_once 'conexion.php';

$error = '';
$exito = '';

// Procesamos el formulario cuando se envía por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validaciones básicas antes de tocar la BD
    if ($nombre === '' || $email === '' || $password === '') {
        $error = 'Todos los campos son obligatorios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Introduce un correo electrónico válido.';
    } elseif (strlen($password) < 4) {
        $error = 'La contraseña debe tener al menos 4 caracteres.';
    } else {
        // Miramos si ya existe una cuenta con ese correo para no duplicar usuarios
        $stmtCheck = $conexion->prepare("SELECT id FROM usuarios WHERE email = ?");
        $stmtCheck->execute([$email]);

        if ($stmtCheck->fetch()) {
            $error = 'Ese correo ya está registrado.';
        } else {
            // Guardamos siempre la contraseña hasheada, nunca en texto plano
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmtInsert = $conexion->prepare(
                "INSERT INTO usuarios (nombre, email, password) VALUES (?, ?, ?)"
            );
            $stmtInsert->execute([$nombre, $email, $hash]);

            // Dejamos la sesión abierta y pasamos directo al panel de despensa
            $_SESSION['usuario_id'] = (int)$conexion->lastInsertId();
            $_SESSION['usuario_nombre'] = $nombre;

            header("Location: dashboard.php");
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro - SalvaCenas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card p-4 shadow-sm border-0">
                    <h3 class="text-center text-success mb-3">🥗 SalvaCenas</h3>
                    <h5 class="text-center text-secondary mb-4">Crear nueva cuenta</h5>

                    <!-- Aviso de validación en cliente vía JavaScript -->
                    <div id="alerta-js-registro" class="alert alert-danger d-none" role="alert"></div>

                    <!-- Mostramos el mensaje de error si falla alguna validación en servidor -->
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>

                    <!-- Repoblamos nombre y email si hubo error para que no tenga que volver a escribirlos -->
                    <form id="form-registro" action="registro.php" method="POST" novalidate>
                        <div class="mb-3">
                            <label class="form-label">Nombre:</label>
                            <input type="text" name="nombre" class="form-control" required value="<?php echo htmlspecialchars($_POST['nombre'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Correo electrónico:</label>
                            <input type="email" name="email" class="form-control" required value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Contraseña:</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Registrarme y entrar</button>
                    </form>

                    <div class="text-center mt-3">
                        <small class="text-muted">¿Ya tienes cuenta? <a href="login.php" class="text-success">Inicia sesión</a></small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Validación en cliente del formulario de registro antes de enviarlo al servidor -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('form-registro');
            const alerta = document.getElementById('alerta-js-registro');

            if (!form || !alerta) return;

            form.addEventListener('submit', function (event) {
                const nombre = form.elements['nombre'].value.trim();
                const email = form.elements['email'].value.trim();
                const password = form.elements['password'].value;

                let mensajeError = '';

                if (nombre === '' || email === '' || password === '') {
                    mensajeError = 'Todos los campos son obligatorios.';
                } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    mensajeError = 'Introduce un correo electrónico válido.';
                } else if (password.length < 4) {
                    mensajeError = 'La contraseña debe tener al menos 4 caracteres.';
                }

                if (mensajeError !== '') {
                    event.preventDefault();
                    alerta.textContent = mensajeError;
                    alerta.classList.remove('d-none');
                } else {
                    alerta.classList.add('d-none');
                }
            });
        });
    </script>
</body>
</html>