<?php
require_once 'conexion.php';

$usuario_id = $_SESSION['usuario_id'] ?? 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nombre_alimento'])) {
    $nombre = trim($_POST['nombre_alimento']);
    $caducidad = $_POST['fecha_caducidad'] ?? '';

    if ($nombre !== '' && $caducidad !== '') {
        $hoy = new DateTime('today');
        $fecha_cad = DateTime::createFromFormat('Y-m-d', $caducidad);

        if ($fecha_cad !== false) {
            $fecha_cad->setTime(0, 0, 0);
            $dias = (int)$hoy->diff($fecha_cad)->format('%r%a');

            if ($dias < 0) {
                $semaforo = 'rojo';
            } elseif ($dias <= 3) {
                $semaforo = 'amarillo';
            } else {
                $semaforo = 'verde';
            }

            $stmt = $conexion->prepare(
                "INSERT INTO alimentos (usuario_id, nombre_alimento, fecha_caducidad, estado_semaforo) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$usuario_id, $nombre, $caducidad, $semaforo]);
            header("Location: dashboard.php");
            exit();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_alimento_id'])) {
    $alimento_id = (int)$_POST['eliminar_alimento_id'];

    if ($alimento_id > 0) {
        $stmt = $conexion->prepare(
            "DELETE FROM alimentos WHERE id = ? AND usuario_id = ?"
        );
        $stmt->execute([$alimento_id, $usuario_id]);
    }

    header("Location: dashboard.php");
    exit();
}

$stmt = $conexion->prepare("SELECT * FROM alimentos WHERE usuario_id = ? ORDER BY fecha_caducidad ASC");
$stmt->execute([$usuario_id]);
$alimentos = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Despensa - SalvaCenas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand text-success" href="dashboard.php">🥗 SalvaCenas</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link active" href="dashboard.php">Despensa</a>
                <a class="nav-link" href="recetas.php">Recetas IA</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="row">
            <div class="col-md-4 mb-4">
                <div class="card p-4 bg-white">
                    <h4 class="mb-3 text-secondary">Añadir Alimento</h4>
                    <form action="dashboard.php" method="POST">
                        <div class="mb-3">
                            <label class="form-label">Nombre del Alimento:</label>
                            <input type="text" class="form-control" name="nombre_alimento" placeholder="Ej. Leche, Tomates..." required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Fecha de Caducidad:</label>
                            <input type="date" class="form-control" name="fecha_caducidad" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Guardar en Despensa</button>
                    </form>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card p-4 bg-white">
                    <h4 class="mb-3 text-secondary">Tu Despensa Inteligente</h4>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Alimento</th>
                                    <th>Caducidad</th>
                                    <th>Estado (Semáforo)</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($alimentos)): ?>
                                    <tr><td colspan="4" class="text-center text-muted">No hay alimentos registrados.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($alimentos as $item): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($item['nombre_alimento'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td><?php echo htmlspecialchars($item['fecha_caducidad'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <?php if($item['estado_semaforo'] === 'verde'): ?>
                                                <span class="badge badge-verde p-2">🟢 Seguro</span>
                                            <?php elseif($item['estado_semaforo'] === 'amarillo'): ?>
                                                <span class="badge badge-amarillo p-2">🟡 Próximo a caducar</span>
                                            <?php else: ?>
                                                <span class="badge badge-rojo p-2">🔴 Caducado / Crítico</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <form action="dashboard.php" method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este alimento de la despensa?');">
                                                <input type="hidden" name="eliminar_alimento_id" value="<?php echo (int)$item['id']; ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm">Eliminar</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>