<?php
// Conexión a BD y control de sesión
require_once 'conexion.php';

// Si no está logueado, fuera de aquí al login
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

$usuario_id = (int)$_SESSION['usuario_id'];

// Recuperamos el nombre si no vino ya en la sesión
if (empty($_SESSION['usuario_nombre'])) {
    $stmtUsuario = $conexion->prepare("SELECT nombre FROM usuarios WHERE id = ?");
    $stmtUsuario->execute([$usuario_id]);
    $filaUsuario = $stmtUsuario->fetch();
    $_SESSION['usuario_nombre'] = $filaUsuario['nombre'] ?? 'Usuario';
}

$nombreUsuario = $_SESSION['usuario_nombre'];

// Pasa ingredientes en español a inglés para que TheMealDB los reconozca bien
function normalizarIngredienteApi(string $ingrediente): string
{
    $limpio = mb_strtolower(trim($ingrediente), 'UTF-8');
    $limpio = strtr($limpio, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'
    ]);

    // Apaños típicos de ingredientes de despensa al inglés de TheMealDB
    $diccionario = [
        'pollo' => 'chicken',
        'pechuga' => 'chicken',
        'carne' => 'beef',
        'ternera' => 'beef',
        'cerdo' => 'pork',
        'salmon' => 'salmon',
        'atun' => 'tuna',
        'pescado' => 'fish',
        'gambas' => 'prawns',
        'langostinos' => 'prawns',
        'huevo' => 'egg',
        'huevos' => 'egg',
        'leche' => 'milk',
        'queso' => 'cheese',
        'mantequilla' => 'butter',
        'yogur' => 'yogurt',
        'tomate' => 'tomato',
        'tomates' => 'tomato',
        'patata' => 'potato',
        'patatas' => 'potato',
        'cebolla' => 'onion',
        'cebollas' => 'onion',
        'ajo' => 'garlic',
        'zanahoria' => 'carrot',
        'zanahorias' => 'carrot',
        'pimiento' => 'pepper',
        'pimientos' => 'pepper',
        'espinacas' => 'spinach',
        'champinones' => 'mushrooms',
        'setas' => 'mushrooms',
        'calabacin' => 'zucchini',
        'berenjena' => 'eggplant',
        'brocoli' => 'broccoli',
        'arroz' => 'rice',
        'pasta' => 'pasta',
        'macarrones' => 'pasta',
        'espaguetis' => 'spaghetti',
        'pan' => 'bread',
        'harina' => 'flour',
        'lentejas' => 'lentils',
        'garbanzos' => 'chickpeas',
        'alubias' => 'beans',
        'manzana' => 'apple',
        'manzanas' => 'apple',
        'platano' => 'banana',
        'platanos' => 'banana',
        'limon' => 'lemon',
        'naranja' => 'orange',
        'chocolate' => 'chocolate',
    ];

    if (isset($diccionario[$limpio])) {
        return $diccionario[$limpio];
    }

    return $limpio;
}

// Petición GET a APIs externas con cURL o file_get_contents según lo que tenga el servidor
function consultarApiJson(string $url): ?array
{
    $json = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $json = curl_exec($ch);
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $contexto = stream_context_create(['http' => ['timeout' => 8]]);
        $json = @file_get_contents($url, false, $contexto);
    }

    if ($json === false || $json === '') {
        return null;
    }

    $datos = json_decode($json, true);
    return is_array($datos) ? $datos : null;
}

// Traduce textos largos de inglés a español con MyMemory, partiéndolos para no pasarnos del límite por petición
function traducirInglesAEspanol(string $texto): string
{
    $texto = trim($texto);
    if ($texto === '') {
        return '';
    }

    $lineas = preg_split('/\R+/', $texto) ?: [$texto];
    $lineasTraducidas = [];

    foreach ($lineas as $linea) {
        $lineaLimpia = trim($linea);
        if ($lineaLimpia === '') {
            continue;
        }

        // Si una línea es muy larga, la troceamos por frases para que no corte mal
        $fragmentos = mb_strlen($lineaLimpia, 'UTF-8') > 450
            ? (preg_split('/(?<=[.!?])\s+/', $lineaLimpia) ?: [$lineaLimpia])
            : [$lineaLimpia];

        $bloqueResultado = [];

        foreach ($fragmentos as $fragmento) {
            $fragmento = trim($fragmento);
            if ($fragmento === '') {
                continue;
            }

            $url = 'https://api.mymemory.translated.net/get?q='
                . urlencode(mb_substr($fragmento, 0, 480, 'UTF-8'))
                . '&langpair=en|es';

            $respuesta = consultarApiJson($url);
            $traducido = $respuesta['responseData']['translatedText'] ?? null;

            // Si MyMemory responde bien, limpiamos entidades HTML; si no, dejamos el original en inglés
            if (
                is_string($traducido)
                && trim($traducido) !== ''
                && strtoupper(trim($traducido)) !== 'INVALID LANGUAGE PAIR'
            ) {
                $bloqueResultado[] = html_entity_decode(trim($traducido), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } else {
                $bloqueResultado[] = $fragmento;
            }
        }

        $lineasTraducidas[] = implode(' ', $bloqueResultado);
    }

    return !empty($lineasTraducidas) ? implode("\n", $lineasTraducidas) : $texto;
}

// Guardar receta (tanto escrita a mano como guardada desde una sugerencia de la API)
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

// Borrar una receta propia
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

// Traemos los alimentos de la despensa ordenados por fecha de caducidad (los urgentes primero)
$stmtAlimentos = $conexion->prepare(
    "SELECT id, nombre_alimento, cantidad, unidad, fecha_caducidad, estado_semaforo
     FROM alimentos
     WHERE usuario_id = ?
     ORDER BY fecha_caducidad ASC"
);
$stmtAlimentos->execute([$usuario_id]);
$alimentos = $stmtAlimentos->fetchAll();

// Búsqueda en TheMealDB combinando varios ingredientes y traduciendo el resultado
$sugerenciasApi = [];
$errorApi = '';
$avisoApi = '';
$ingredientesSeleccionados = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buscar_api'])) {
    // Recogemos los checkboxes marcados sin duplicados
    $rawSeleccionados = $_POST['ingredientes_busqueda'] ?? [];
    if (is_array($rawSeleccionados)) {
        foreach ($rawSeleccionados as $ing) {
            $limpio = trim((string)$ing);
            if ($limpio !== '' && !in_array($limpio, $ingredientesSeleccionados, true)) {
                $ingredientesSeleccionados[] = $limpio;
            }
        }
    }

    // Sumamos también lo que haya escrito a mano separado por comas
    $extraTexto = trim((string)($_POST['ingredientes_extra'] ?? ''));
    if ($extraTexto !== '') {
        foreach (explode(',', $extraTexto) as $trozo) {
            $limpio = trim($trozo);
            if ($limpio !== '' && !in_array($limpio, $ingredientesSeleccionados, true)) {
                $ingredientesSeleccionados[] = $limpio;
            }
        }
    }

    if (empty($ingredientesSeleccionados)) {
        $errorApi = 'Selecciona al menos un ingrediente de tu despensa o escríbelo para buscar recetas.';
    } else {
        $puntuacionMeals = [];
        $huboErrorRed = false;
        $terminosConsultados = [];

        // Consultamos por ingrediente y contamos en cuántas búsquedas aparece cada receta
        foreach ($ingredientesSeleccionados as $ingOriginal) {
            $terminoApi = normalizarIngredienteApi($ingOriginal);
            if (isset($terminosConsultados[$terminoApi])) {
                continue;
            }
            $terminosConsultados[$terminoApi] = $ingOriginal;

            $urlFiltro = 'https://www.themealdb.com/api/json/v1/1/filter.php?i=' . urlencode($terminoApi);
            $respuestaFiltro = consultarApiJson($urlFiltro);

            if ($respuestaFiltro === null) {
                $huboErrorRed = true;
                continue;
            }

            if (!empty($respuestaFiltro['meals'])) {
                foreach ($respuestaFiltro['meals'] as $meal) {
                    $idMeal = $meal['idMeal'] ?? '';
                    if ($idMeal === '') {
                        continue;
                    }
                    if (!isset($puntuacionMeals[$idMeal])) {
                        $puntuacionMeals[$idMeal] = [
                            'idMeal' => $idMeal,
                            'coincidencias' => 0,
                            'ingredientes_coincidentes' => [],
                        ];
                    }
                    $puntuacionMeals[$idMeal]['coincidencias']++;
                    $puntuacionMeals[$idMeal]['ingredientes_coincidentes'][] = $ingOriginal;
                }
            }
        }

        if (empty($puntuacionMeals)) {
            $errorApi = $huboErrorRed
                ? 'No se pudo conectar con TheMealDB. Revisa tu conexión a internet.'
                : 'No se encontraron recetas con los ingredientes seleccionados (' . implode(', ', $ingredientesSeleccionados) . ').';
        } else {
            // Ordenamos de más coincidencias a menos para mostrar primero lo que mejor encaja
            usort($puntuacionMeals, function (array $a, array $b): int {
                return $b['coincidencias'] <=> $a['coincidencias'];
            });

            $totalTerminosUnicos = count($terminosConsultados);
            $mejorCoincidencia = $puntuacionMeals[0]['coincidencias'];

            if ($totalTerminosUnicos > 1 && $mejorCoincidencia < $totalTerminosUnicos) {
                $avisoApi = 'No hay recetas que incluyan los ' . $totalTerminosUnicos . ' ingredientes a la vez; se muestran las que más ingredientes combinan.';
            }

            // Limitamos a 3 recetas para no hacer demasiadas llamadas de traducción y tardar demasiado
            $listaBreve = array_slice($puntuacionMeals, 0, 3);

            foreach ($listaBreve as $itemMeal) {
                $urlDetalle = 'https://www.themealdb.com/api/json/v1/1/lookup.php?i=' . urlencode($itemMeal['idMeal']);
                $respuestaDetalle = consultarApiJson($urlDetalle);

                if (!empty($respuestaDetalle['meals'][0])) {
                    $detalle = $respuestaDetalle['meals'][0];
                    $listaIngredientes = [];

                    // TheMealDB guarda ingredientes y medidas en campos separados del 1 al 20
                    for ($i = 1; $i <= 20; $i++) {
                        $ing = trim((string)($detalle['strIngredient' . $i] ?? ''));
                        $medida = trim((string)($detalle['strMeasure' . $i] ?? ''));
                        if ($ing !== '') {
                            $listaIngredientes[] = $medida !== '' ? ($ing . ' (' . $medida . ')') : $ing;
                        }
                    }

                    $tituloOriginal = trim((string)($detalle['strMeal'] ?? 'Receta sugerida'));
                    $categoriaOriginal = trim((string)($detalle['strCategory'] ?? ''));
                    $ingredientesOriginal = implode(', ', $listaIngredientes);
                    $pasosOriginal = trim((string)($detalle['strInstructions'] ?? ''));

                    $sugerenciasApi[] = [
                        'titulo' => traducirInglesAEspanol($tituloOriginal),
                        'imagen' => $detalle['strMealThumb'] ?? '',
                        'categoria' => $categoriaOriginal !== '' ? traducirInglesAEspanol($categoriaOriginal) : '',
                        'coincidencias' => $itemMeal['coincidencias'],
                        'total_buscados' => $totalTerminosUnicos,
                        'lista_coincidentes' => implode(', ', $itemMeal['ingredientes_coincidentes']),
                        'ingredientes' => traducirInglesAEspanol($ingredientesOriginal),
                        'pasos' => traducirInglesAEspanol($pasosOriginal),
                    ];
                }
            }
        }
    }
}

// Recetas guardadas por el usuario (últimas creadas primero)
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
            <div class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <a class="nav-link" href="dashboard.php">Despensa</a>
                <a class="nav-link active" href="recetas.php">Recetas IA</a>
                <span class="navbar-text text-secondary fw-semibold">
                    👤 <?php echo htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <a class="nav-link text-danger" href="logout.php">Cerrar sesión</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Buscador de recetas por ingredientes con TheMealDB + traducción -->
        <div class="card p-4 bg-white shadow-sm mb-4 border-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h4 class="mb-1 text-success">Propuestas automáticas según tu despensa</h4>
                    <small class="text-muted">Selecciona uno o varios ingredientes de tu despensa para buscar recetas que los combinen.</small>
                </div>
            </div>

            <form action="recetas.php" method="POST">
                <input type="hidden" name="buscar_api" value="1">

                <?php if (!empty($alimentos)): ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold d-block">Selecciona los ingredientes de tu despensa:</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($alimentos as $idx => $item): ?>
                                <?php
                                $estado = $item['estado_semaforo'] ?? 'verde';
                                $icono = $estado === 'verde' ? '🟢' : ($estado === 'amarillo' ? '🟡' : '🔴');
                                $nombreItem = $item['nombre_alimento'];
                                $cantDisp = rtrim(rtrim(number_format((float)($item['cantidad'] ?? 1), 2, '.', ''), '0'), '.');
                                $unidDisp = $item['unidad'] ?? 'unidades';
                                $checked = in_array($nombreItem, $ingredientesSeleccionados, true) ? 'checked' : '';
                                $checkId = 'busqueda_ing_' . $idx;
                                ?>
                                <input
                                    type="checkbox"
                                    class="btn-check"
                                    name="ingredientes_busqueda[]"
                                    id="<?php echo $checkId; ?>"
                                    value="<?php echo htmlspecialchars($nombreItem, ENT_QUOTES, 'UTF-8'); ?>"
                                    autocomplete="off"
                                    <?php echo $checked; ?>
                                >
                                <label class="btn btn-outline-success btn-sm" for="<?php echo $checkId; ?>">
                                    <?php echo $icono . ' ' . htmlspecialchars($nombreItem . " ({$cantDisp} {$unidDisp})", ENT_QUOTES, 'UTF-8'); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="row g-2 align-items-end">
                    <div class="col-md-8">
                        <label class="form-label">Ingredientes extra (opcional, separados por coma):</label>
                        <input
                            type="text"
                            name="ingredientes_extra"
                            class="form-control"
                            placeholder="Ej. Cebolla, Ajo, Queso..."
                            value="<?php echo htmlspecialchars($_POST['ingredientes_extra'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-success w-100">Buscar recetas con seleccionados</button>
                    </div>
                </div>
            </form>

            <?php if ($errorApi !== ''): ?>
                <div class="alert alert-warning mt-3 mb-0"><?php echo htmlspecialchars($errorApi, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if ($avisoApi !== ''): ?>
                <div class="alert alert-info mt-3 mb-0"><?php echo htmlspecialchars($avisoApi, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if (!empty($sugerenciasApi)): ?>
                <div class="row mt-3">
                    <?php foreach ($sugerenciasApi as $sugerencia): ?>
                        <div class="col-md-4 mb-3">
                            <div class="card h-100 border">
                                <?php if ($sugerencia['imagen'] !== ''): ?>
                                    <img src="<?php echo htmlspecialchars($sugerencia['imagen'], ENT_QUOTES, 'UTF-8'); ?>" class="card-img-top" alt="<?php echo htmlspecialchars($sugerencia['titulo'], ENT_QUOTES, 'UTF-8'); ?>" style="height: 170px; object-fit: cover;">
                                <?php endif; ?>
                                <div class="card-body d-flex flex-column">
                                    <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($sugerencia['titulo'], ENT_QUOTES, 'UTF-8'); ?></h6>
                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                        <?php if ($sugerencia['categoria'] !== ''): ?>
                                            <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($sugerencia['categoria'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                                            Coincide: <?php echo (int)$sugerencia['coincidencias']; ?>/<?php echo (int)$sugerencia['total_buscados']; ?>
                                        </span>
                                    </div>
                                    <p class="small text-success mb-1">
                                        <strong>Usa de tu selección:</strong> <?php echo htmlspecialchars($sugerencia['lista_coincidentes'], ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                    <p class="small text-muted mb-2">
                                        <strong>Ingredientes:</strong> <?php echo htmlspecialchars(mb_strimwidth($sugerencia['ingredientes'], 0, 120, '...'), ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                    <p class="small text-secondary flex-grow-1">
                                        <?php echo htmlspecialchars(mb_strimwidth($sugerencia['pasos'], 0, 140, '...'), ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                    <!-- Mandamos la sugerencia ya traducida en campos ocultos para guardarla tal cual -->
                                    <form action="recetas.php" method="POST" class="mt-2">
                                        <input type="hidden" name="titulo" value="<?php echo htmlspecialchars($sugerencia['titulo'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="ingredientes_usados" value="<?php echo htmlspecialchars($sugerencia['ingredientes'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="pasos" value="<?php echo htmlspecialchars($sugerencia['pasos'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="submit" class="btn btn-success btn-sm w-100">Guardar en mi recetario</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="row">
            <!-- Formulario para crear receta a mano apoyándose en lo que hay en despensa -->
            <div class="col-md-5 mb-4">
                <div class="card p-4 bg-white shadow-sm">
                    <h4 class="mb-3 text-secondary">Nueva Receta Manual</h4>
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
                                <!-- Botones rápidos para añadir ingredientes de un toque -->
                                <div class="d-flex flex-wrap gap-2 mb-3">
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
                                        $cantDisp = rtrim(rtrim(number_format((float)($item['cantidad'] ?? 1), 2, '.', ''), '0'), '.');
                                        $unidDisp = $item['unidad'] ?? 'unidades';
                                        ?>
                                        <button
                                            type="button"
                                            class="badge <?php echo $claseBadge; ?> border-0 p-2 ingrediente-chip"
                                            style="cursor: pointer;"
                                            data-ingrediente="<?php echo htmlspecialchars($item['nombre_alimento'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-unidad="<?php echo htmlspecialchars($unidDisp, ENT_QUOTES, 'UTF-8'); ?>"
                                            title="Disponible: <?php echo htmlspecialchars("{$cantDisp} {$unidDisp}", ENT_QUOTES, 'UTF-8'); ?> | Caduca: <?php echo htmlspecialchars($item['fecha_caducidad'], ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                            <?php echo $icono . ' ' . htmlspecialchars($item['nombre_alimento'] . " ({$cantDisp} {$unidDisp})", ENT_QUOTES, 'UTF-8'); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Selector con cantidad y unidad para meter el ingrediente más fino -->
                                <div class="border rounded p-3 bg-light mb-3">
                                    <label class="form-label fw-semibold">Añadir ingrediente con cantidad:</label>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-5">
                                            <select id="select_ingrediente_receta" class="form-select form-select-sm">
                                                <?php foreach ($alimentos as $item): ?>
                                                    <?php
                                                    $cantDisp = rtrim(rtrim(number_format((float)($item['cantidad'] ?? 1), 2, '.', ''), '0'), '.');
                                                    $unidDisp = $item['unidad'] ?? 'unidades';
                                                    ?>
                                                    <option
                                                        value="<?php echo htmlspecialchars($item['nombre_alimento'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-cantidad="<?php echo htmlspecialchars($cantDisp, ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-unidad="<?php echo htmlspecialchars($unidDisp, ENT_QUOTES, 'UTF-8'); ?>"
                                                    >
                                                        <?php echo htmlspecialchars($item['nombre_alimento'] . " (Disp: {$cantDisp} {$unidDisp})", ENT_QUOTES, 'UTF-8'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="number" step="0.01" min="0.01" id="cantidad_ingrediente_receta" class="form-control form-control-sm" value="1" placeholder="Cant.">
                                        </div>
                                        <div class="col-md-4">
                                            <select id="unidad_ingrediente_receta" class="form-select form-select-sm">
                                                <option value="unidades">unidades</option>
                                                <option value="gramos">gramos</option>
                                                <option value="kilos">kilos</option>
                                                <option value="mililitros">mililitros</option>
                                                <option value="litros">litros</option>
                                            </select>
                                        </div>
                                    </div>
                                    <button type="button" id="btn_agregar_ingrediente_cantidad" class="btn btn-outline-success btn-sm w-100">
                                        + Añadir al campo Ingredientes
                                    </button>
                                </div>
                            <?php endif; ?>

                            <label class="form-label">Ingredientes:</label>
                            <textarea id="ingredientes_usados" class="form-control" name="ingredientes_usados" rows="2" placeholder="Ej. 2 unidades de huevos, 300 gramos de patatas..." required></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Pasos:</label>
                            <textarea class="form-control" name="pasos" rows="4" placeholder="1. Batir..." required></textarea>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Guardar Receta</button>
                    </form>
                </div>
            </div>

            <!-- Listado de recetas que ya tiene guardadas el usuario -->
            <div class="col-md-7">
                <h4 class="mb-3 text-secondary">Recetario Guardado</h4>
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
            const selectIng = document.getElementById('select_ingrediente_receta');
            const inputCant = document.getElementById('cantidad_ingrediente_receta');
            const selectUnid = document.getElementById('unidad_ingrediente_receta');
            const btnAgregar = document.getElementById('btn_agregar_ingrediente_cantidad');
            const textarea = document.getElementById('ingredientes_usados');
            const chips = document.querySelectorAll('.ingrediente-chip');

            if (!textarea) return;

            // Ajusta automáticamente el selector de unidad a la unidad que tiene ese alimento en la despensa
            function sincronizarDesdeSelect() {
                if (!selectIng || !selectUnid) return;
                const opt = selectIng.options[selectIng.selectedIndex];
                if (!opt) return;
                const unidadDisp = opt.getAttribute('data-unidad');
                if (unidadDisp) {
                    selectUnid.value = unidadDisp;
                }
            }

            if (selectIng) {
                selectIng.addEventListener('change', sincronizarDesdeSelect);
                sincronizarDesdeSelect();
            }

            // Vuelca el ingrediente con cantidad y unidad al textarea separado por comas
            if (btnAgregar && selectIng && inputCant && selectUnid) {
                btnAgregar.addEventListener('click', function () {
                    const nombre = selectIng.value.trim();
                    const cant = parseFloat(inputCant.value);
                    const unid = selectUnid.value;

                    if (!nombre || isNaN(cant) || cant <= 0) return;

                    const entrada = `${cant} ${unid} de ${nombre}`;
                    const actual = textarea.value.trim();
                    textarea.value = actual === '' ? entrada : `${actual}, ${entrada}`;
                });
            }

            // Al pulsar una etiqueta de alimento, la añade o quita si ya estaba escrita
            chips.forEach(function (chip) {
                chip.addEventListener('click', function () {
                    const ingrediente = chip.getAttribute('data-ingrediente').trim();
                    if (!ingrediente) return;

                    const actuales = textarea.value
                        .split(',')
                        .map(item => item.trim())
                        .filter(item => item.length > 0);

                    const existe = actuales.some(item => item.toLowerCase() === ingrediente.toLowerCase());

                    if (existe) {
                        const filtrados = actuales.filter(item => item.toLowerCase() !== ingrediente.toLowerCase());
                        textarea.value = filtrados.join(', ');
                        chip.classList.remove('opacity-75');
                    } else {
                        actuales.push(ingrediente);
                        textarea.value = actuales.join(', ');
                        chip.classList.add('opacity-75');
                    }
                });
            });
        });
    </script>
</body>
</html>