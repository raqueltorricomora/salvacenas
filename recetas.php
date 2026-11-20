<?php
require_once 'conexion.php';

$usuario_id = $_SESSION['usuario_id'] ?? 1;

// 1. Guardar nueva receta
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['titulo'])) {
    $titulo = trim($_POST['titulo']);
    $ingredientes = trim($_POST['ingredientes_usados'] ?? '');
    $pasos = trim($_POST['pasos'] ?? '');

    if ($titulo !== '' && $ingredientes !== '' && $pasos !== '') {
        $stmt = $conexion->prepare(
            "INSERT INTO recetas (usuario_id, titulo, ingredientes_usados, pasos) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$usuario_id, $titulo, $ingredientes, $pasos]);
        header("Location: recetas.php");
        exit();
    }
}

// 2. Borrar receta
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_receta_id'])) {
    $receta_id = (int)$_POST['eliminar_receta_id'];

    if ($receta_id > 0) {
        $stmt = $conexion->prepare(
            "DELETE FROM recetas WHERE id = ? AND usuario_id = ?"
        );
        $stmt->execute([$receta_id, $usuario_id]);
    }

    header("Location: recetas.php");
    exit();
}

// 3. Consultar alimentos de la despensa para elegir ingredientes
$stmtAlimentos = $conexion->prepare(
    "SELECT id, nombre_alimento, fecha_caducidad, estado_semaforo
     FROM alimentos
     WHERE usuario_id = ?
     ORDER BY fecha_caducidad ASC"
);
$stmtAlimentos->execute([$usuario_id]);
$alimentos = $stmtAlimentos->fetchAll();

// 4. Consultar recetas del usuario
$stmt = $conexion->prepare("SELECT * FROM recetas WHERE usuario_id = ? ORDER BY id DESC");
$stmt->execute([$usuario_id]);
$recetas = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recetario - SalvaCenas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand text-success" href="dashboard.php">🥗 SalvaCenas</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php">Despensa</a>
                <a class="nav-link active" href="recetas.php">Recetas IA</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="row">
            <div class="col-md-5 mb-4">
                <div class="card p-4 bg-white shadow-sm">
                    <h4 class="mb-3 text-secondary">Nueva Receta Inteligente</h4>
                    <form action="recetas.php" method="POST">
                        <div class="mb-3">
                            <label class="form-label">Título de la Receta:</label>
                            <input type="text" class="form-control" name="titulo" placeholder="Ej. Tortilla de aprovechamiento" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label d-block">Elegir ingredientes de tu despensa:</label>
                            <?php if (empty($alimentos)): ?>
                                <small class="text-muted d-block mb-2">No tienes alimentos registrados en la despensa.</small>
                            <?php else: ?>
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    <?php foreach ($alimentos as $item): ?>
                                        <?php
                                        $estado = $item['estado_semaforo'] ?? 'verde';
                                        if ($estado === 'verde') {
                                            $claseBadge = 'badge-verde';
                                            $icono = '🟢';
                                        } elseif ($estado === 'amarillo') {
                                            $claseBadge = 'badge-amarillo';
                                            $icono = '🟡';
                                        } else {
                                            $claseBadge = 'badge-rojo';
                                            $icono = '🔴';
                                        }
                                        ?>
                                        <button
                                            type="button"
                                            class="badge <?php echo $claseBadge; ?> border-0 p-2 ingrediente-chip"
                                            style="cursor: pointer;"
                                            data-ingrediente="<?php echo htmlspecialchars($item['nombre_alimento'], ENT_QUOTES, 'UTF-8'); ?>"
                                            title="Caduca: <?php echo htmlspecialchars($item['fecha_caducidad'], ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                            <?php echo $icono . ' ' . htmlspecialchars($item['nombre_alimento'], ENT_QUOTES, 'UTF-8'); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <small class="text-muted d-block mb-2">Haz clic en un alimento para añadirlo o quitarlo.</small>
                            <?php endif; ?>

                            <label class="form-label">Ingredientes:</label>
                            <textarea id="ingredientes_usados" class="form-control" name="ingredientes_usados" rows="2" placeholder="Ej. Huevos, patatas..." required></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Pasos:</label>
                            <textarea class="form-control" name="pasos" rows="4" placeholder="1. Batir..." required></textarea>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Guardar Receta</button>
                    </form>
                </div>
            </div>

            <div class="col-md-7">
                <h4 class="mb-3 text-secondary">Recetario Sugerido</h4>
                <?php if (empty($recetas)): ?>
                    <div class="alert alert-light border text-muted">Aún no hay recetas guardadas.</div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($recetas as $receta): ?>
                            <div class="col-md-12 mb-3">
                                <div class="card p-3 shadow-sm border-start border-success border-4">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <h5 class="text-dark fw-bold mb-1"><?php echo htmlspecialchars($receta['titulo'], ENT_QUOTES, 'UTF-8'); ?></h5>
                                        <form action="recetas.php" method="POST" class="d-inline" onsubmit="return confirm('¿Borrar esta receta?');">
                                            <input type="hidden" name="eliminar_receta_id" value="<?php echo (int)$receta['id']; ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Borrar</button>
                                        </form>
                                    </div>
                                    <p class="mb-1 text-muted"><strong>Ingredientes:</strong> <?php echo htmlspecialchars($receta['ingredientes_usados'], ENT_QUOTES, 'UTF-8'); ?></p>
                                    <hr class="my-2">
                                    <p class="mb-0 text-secondary"><strong>Preparación:</strong><br><?php echo nl2br(htmlspecialchars($receta['pasos'], ENT_QUOTES, 'UTF-8')); ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const textarea = document.getElementById('ingredientes_usados');
            const chips = document.querySelectorAll('.ingrediente-chip');

            if (!textarea || chips.length === 0) return;

            chips.forEach(function (chip) {
                chip.addEventListener('click', function () {
                    const ingrediente = chip.getAttribute('data-ingrediente').trim();
                    if (!ingrediente) return;

                    const partes = textarea.value
                        .split(',')
                        .map(function (item) { return item.trim(); })
                        .filter(function (item) { return item.length > 0; });

                    const indice = partes.findIndex(function (item) {
                        return item.toLowerCase() === ingrediente.toLowerCase();
                    });

                    if (indice >= 0) {
                        partes.splice(indice, 1);
                        chip.classList.remove('opacity-75');
                    } else {
                        partes.push(ingrediente);
                        chip.classList.add('opacity-75');
                    }

                    textarea.value = partes.join(', ');
                });
            });
        });
    </script>
</body>
</html>