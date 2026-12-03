<?php
// Cargamos la conexión a la BD y la configuración de sesión
require_once 'conexion.php';

// Si no hay usuario logueado, mandamos al login para que nadie entre directo aquí
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

$usuario_id = (int)$_SESSION['usuario_id'];

// Si por algún motivo no está guardado el nombre en sesión, lo sacamos de la tabla usuarios
if (empty($_SESSION['usuario_nombre'])) {
    $stmtUsuario = $conexion->prepare("SELECT nombre FROM usuarios WHERE id = ?");
    $stmtUsuario->execute([$usuario_id]);
    $filaUsuario = $stmtUsuario->fetch();
    $_SESSION['usuario_nombre'] = $filaUsuario['nombre'] ?? 'Usuario';
}

$nombreUsuario = $_SESSION['usuario_nombre'];

// Alta de un alimento nuevo desde el formulario lateral
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nombre_alimento'])) {
    // Lista cerrada de unidades permitidas para evitar valores raros
    $unidadesValidas = ['mililitros', 'litros', 'gramos', 'kilos', 'unidades'];
    $nombre = trim($_POST['nombre_alimento']);
    $cantidad = isset($_POST['cantidad']) ? (float)$_POST['cantidad'] : 0;
    $unidad = $_POST['unidad'] ?? 'unidades';
    $caducidad = $_POST['fecha_caducidad'] ?? '';

    if (!in_array($unidad, $unidadesValidas, true)) {
        $unidad = 'unidades';
    }

    // Solo guardamos si hay nombre, cantidad mayor que cero y fecha
    if ($nombre !== '' && $cantidad > 0 && $caducidad !== '') {
        $hoy = new DateTime('today');
        $fecha_cad = DateTime::createFromFormat('Y-m-d', $caducidad);

        if ($fecha_cad !== false) {
            // Ponemos la hora a 00:00:00 en ambas fechas para que el cálculo de días no baile por horas
            $fecha_cad->setTime(0, 0, 0);
            $dias = (int)$hoy->diff($fecha_cad)->format('%r%a');

            // Regla del semáforo: rojo si ya pasó, amarillo si queda hoy o hasta 3 días, verde si falta más
            if ($dias < 0) {
                $semaforo = 'rojo';
            } elseif ($dias <= 3) {
                $semaforo = 'amarillo';
            } else {
                $semaforo = 'verde';
            }

            $stmt = $conexion->prepare(
                "INSERT INTO alimentos (usuario_id, nombre_alimento, cantidad, unidad, fecha_caducidad, estado_semaforo)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$usuario_id, $nombre, $cantidad, $unidad, $caducidad, $semaforo]);

            // Redirigimos tras insertar para evitar reenviar el POST si el usuario recarga la página
            header("Location: dashboard.php");
            exit();
        }
    }
}

// Borrado de un alimento (filtramos también por usuario_id para no borrar lo de otra cuenta)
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

// Cargamos los alimentos del usuario ordenados de más próximos a caducar a más lejanos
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

    <!-- Barra superior común de navegación -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand text-success" href="dashboard.php">🥗 SalvaCenas</a>
            <div class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <a class="nav-link active" href="dashboard.php">Despensa</a>
                <a class="nav-link" href="recetas.php">Recetas IA</a>
                <span class="navbar-text text-secondary fw-semibold">
                    👤 <?php echo htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <a class="nav-link text-danger" href="logout.php">Cerrar sesión</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="row">
            <!-- Columna izquierda: formulario para meter cosas en la despensa -->
            <div class="col-md-4 mb-4">
                <div class="card p-4 bg-white">
                    <h4 class="mb-3 text-secondary">Añadir Alimento</h4>
                    <div id="alerta-js-alimento" class="alert alert-danger d-none" role="alert"></div>
                    <form id="form-alimento" action="dashboard.php" method="POST" novalidate>
                        <div class="mb-3">
                            <label class="form-label">Nombre del Alimento:</label>
                            <input type="text" class="form-control" name="nombre_alimento" placeholder="Ej. Leche, Tomates..." required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label">Cantidad:</label>
                                <input type="number" step="0.01" min="0.01" name="cantidad" class="form-control" value="1" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Unidad:</label>
                                <select name="unidad" class="form-select" required>
                                    <option value="unidades">unidades</option>
                                    <option value="gramos">gramos</option>
                                    <option value="kilos">kilos</option>
                                    <option value="mililitros">mililitros</option>
                                    <option value="litros">litros</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Fecha de Caducidad:</label>
                            <input type="date" class="form-control" name="fecha_caducidad" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Guardar en Despensa</button>
                    </form>
                </div>
            </div>

            <!-- Columna derecha: tabla con lo que hay guardado y su estado de caducidad -->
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
                                        <?php
                                        // Quitamos ceros sobrantes a la derecha (por ejemplo 1.00 -> 1, 0.50 -> 0.5) para que se lea más limpio
                                        $cantidadFormateada = rtrim(rtrim(number_format((float)($item['cantidad'] ?? 1), 2, '.', ''), '0'), '.');
                                        $unidadTexto = htmlspecialchars($item['unidad'] ?? 'unidades', ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($item['nombre_alimento'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span class="text-muted small ms-2">
                                                    (<?php echo htmlspecialchars($cantidadFormateada, ENT_QUOTES, 'UTF-8') . ' ' . $unidadTexto; ?>)
                                                </span>
                                            </td>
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

    <!-- JS de Bootstrap para componentes interactivos -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Validación rápida en cliente antes de mandar el formulario de alimentos -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('form-alimento');
            const alerta = document.getElementById('alerta-js-alimento');

            if (!form || !alerta) return;

            form.addEventListener('submit', function (event) {
                const nombre = form.elements['nombre_alimento'].value.trim();
                const cantidad = parseFloat(form.elements['cantidad'].value);
                const fecha = form.elements['fecha_caducidad'].value;

                let mensajeError = '';

                if (nombre === '') {
                    mensajeError = 'Escribe el nombre del alimento.';
                } else if (isNaN(cantidad) || cantidad <= 0) {
                    mensajeError = 'La cantidad debe ser mayor que cero.';
                } else if (!fecha) {
                    mensajeError = 'Selecciona una fecha de caducidad.';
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