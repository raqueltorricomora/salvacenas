<?php
// Arranca la sesión (si no estaba abierta ya) y conecta con la base de datos
require_once 'conexion.php';

$error = '';

// Solo comprobamos credenciales cuando llega el formulario por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Evitamos ir a la base de datos si falta alguno de los dos campos
    if ($email === '' || $password === '') {
        $error = 'Introduce correo y contraseña.';
    } else {
        // Buscamos al usuario por correo usando consulta preparada
        $stmt = $conexion->prepare("SELECT id, nombre, password FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        // Comprobamos la contraseña introducida contra el hash guardado en la BD
        if ($usuario && password_verify($password, $usuario['password'])) {
            $_SESSION['usuario_id'] = (int)$usuario['id'];
            $_SESSION['usuario_nombre'] = $usuario['nombre'];

            // Entramos directo a la despensa y cortamos ejecución tras la redirección
            header("Location: dashboard.php");
            exit();
        } else {
            // Mensaje genérico para no dar pistas de si existe o no ese correo
            $error = 'Correo o contraseña incorrectos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - SalvaCenas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card p-4 shadow-sm border-0">
                    <h3 class="text-center text-success mb-3">🥗 SalvaCenas</h3>
                    <h5 class="text-center text-secondary mb-4">Iniciar sesión</h5>

                    <!-- Muestra el fallo de validación o de credenciales si lo hay -->
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>

                    <!-- Mantenemos el correo escrito si hubo error para que no tenga que volver a teclearlo -->
                    <form action="login.php" method="POST">
                        <div class="mb-3">
                            <label class="form-label">Correo electrónico:</label>
                            <input type="email" name="email" class="form-control" required value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Contraseña:</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Entrar</button>
                    </form>

                    <div class="text-center mt-3">
                        <small class="text-muted">¿No tienes cuenta? <a href="registro.php" class="text-success">Regístrate aquí</a></small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>