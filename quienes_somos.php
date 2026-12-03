<?php
require_once __DIR__ . '/auth.php';   // abre la sesión: si ya inició sesión, el botón lleva a su panel
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/servicios_info.php';

/* Datos de la clínica*/
$CLINICA = [
    'nombre'    => 'VetAgenda',
    'ciudad'    => 'Talca',
    'direccion' => 'Av. San Miguel 3450',
    'region'    => 'Región del Maule, Chile',
    'telefono'  => '+56 71 234 5678',   
    'correo'    => 'contacto@vetagenda.cl',   
];


$HORARIO = [
    1 => [['09:00', '13:00'], ['14:00', '18:00']],
    2 => [['09:00', '13:00'], ['14:00', '18:00']],
    3 => [['09:00', '13:00'], ['14:00', '18:00']],
    4 => [['09:00', '13:00'], ['14:00', '18:00']],
    5 => [['09:00', '13:00'], ['14:00', '18:00']],
    6 => [['10:00', '14:00']],
    0 => [],
];
$DIAS = [0 => 'domingo', 1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado'];

/** Texto de estado: «Abierto ahora…» o «Cerrado ahora…» con la próxima apertura. */
function estadoAtencion(array $horario, array $dias): array {
    $ahora = date('H:i');
    $w = (int)date('w');
    foreach ($horario[$w] as [$ini, $fin]) {
        if ($ahora >= $ini && $ahora < $fin) {
            return [true, "Abierto ahora, hasta las $fin"];
        }
    }
    foreach ($horario[$w] as [$ini, $fin]) {
        if ($ahora < $ini) return [false, "Cerrado ahora, abrimos hoy a las $ini"];
    }
    for ($i = 1; $i <= 7; $i++) {
        $d = ($w + $i) % 7;
        if (!empty($horario[$d])) {
            $cuando = $i === 1 ? 'mañana' : 'el ' . $dias[$d];
            return [false, "Cerrado ahora, abrimos $cuando a las " . $horario[$d][0][0]];
        }
    }
    return [false, 'Cerrado ahora'];
}
[$abierto, $textoEstado] = estadoAtencion($HORARIO, $DIAS);
$hoySemana = (int)date('w');

// Servicios y equipo desde la base de datos (si algo falla, la página sigue mostrándose)
$servicios = [];
$equipo = [];
try {
    $servicios = $pdo->query('SELECT nombre_servicio, duracion_minutos FROM servicios ORDER BY duracion_minutos ASC, nombre_servicio ASC')->fetchAll();
    $equipo = $pdo->query('SELECT nombre, especialidad FROM veterinarios ORDER BY CAST(id_veterinario AS UNSIGNED)')->fetchAll();
} catch (Throwable $e) {
    error_log('VetAgenda landing: ' . $e->getMessage());
}

$logueado = !empty($_SESSION['usuario_id']);
$direccionCompleta = $CLINICA['direccion'] . ', ' . $CLINICA['ciudad'] . ', Chile';
$mapaQ = urlencode($direccionCompleta);
$h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $h($CLINICA['nombre']) ?> · Clínica veterinaria en <?= $h($CLINICA['ciudad']) ?></title>
    <meta name="description" content="Clínica veterinaria en <?= $h($CLINICA['ciudad']) ?>. Medicina general, vacunación, controles y cirugía menor. Agenda tu hora en línea y revisa la ficha clínica de tu mascota.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&family=Fraunces:opsz,wght@9..144,500;9..144,600&display=swap">
    <link rel="stylesheet" href="assets/landing.css?v=1">
</head>
<body>
    <a class="saltar" href="#contenido">Saltar al contenido</a>

    <header class="lp-top">
        <div class="lp-wrap lp-top-in">
            <a class="lp-brand" href="quienes_somos.php">
                <img src="assets/logo.png" alt="" width="44" height="44">
                <span><strong><?= $h($CLINICA['nombre']) ?></strong><small>Clínica veterinaria</small></span>
            </a>
            <nav class="lp-nav" aria-label="Secciones">
                <a href="#nosotros">Quiénes somos</a>
                <a href="#servicios">Servicios</a>
                <a href="#equipo">Equipo</a>
                <a href="#ubicacion">Ubicación</a>
            </nav>
            <?php if ($logueado): ?>
                <a class="lp-login" href="<?= $h(urlPanelPorRol($_SESSION['rol'] ?? '')) ?>">Ir a mi panel</a>
            <?php else: ?>
                <a class="lp-login" href="login.php">Iniciar sesión</a>
            <?php endif; ?>
        </div>
    </header>

    <main id="contenido">
        <section class="lp-hero">
            <div class="lp-wrap lp-hero-in">
                <div class="lp-hero-txt">
                    <h1>Veterinaria en <?= $h($CLINICA['ciudad']) ?>, con la ficha de tu mascota siempre al día</h1>
                    <p class="lp-lead">Agenda tu hora en línea, recibe un recordatorio por correo el día antes y revisa lo que anotó el veterinario después de cada atención.</p>
                    <div class="lp-acciones">
                        <a class="lp-btn lp-btn-primario" href="registro.php">Agendar una hora</a>
                        <a class="lp-btn lp-btn-suave" href="#ubicacion">Cómo llegar</a>
                    </div>
                    <p class="lp-nota">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
                </div>
                <div class="lp-hero-vis">
                    <div class="lp-logo-disco"><img src="assets/logo.png" alt="Logo de <?= $h($CLINICA['nombre']) ?>: un veterinario junto a un perro, un gato y un ave dentro de un corazón" width="420" height="390"></div>
                    <p class="lp-estado <?= $abierto ? 'abierto' : 'cerrado' ?>" role="status">
                        <span class="lp-punto" aria-hidden="true"></span><?= $h($textoEstado) ?>
                    </p>
                </div>
            </div>
        </section>

        <section class="lp-sec" id="nosotros">
            <div class="lp-wrap lp-dos">
                <div>
                    <h2>Una clínica de barrio con todo en orden</h2>
                </div>
                <div class="lp-texto">
                    <p><?= $h($CLINICA['nombre']) ?> es una clínica veterinaria de <?= $h($CLINICA['ciudad']) ?>, en la <?= $h($CLINICA['region']) ?>. Atendemos perros, gatos y mascotas exóticas con medicina general, vacunación, controles y cirugía menor.</p>
                    <p>Trabajamos con agenda en línea para que cada consulta tenga su propio bloque de tiempo y nunca se solape con otra. Si necesitas cambiar tu hora, la confirmas o la cancelas desde tu cuenta o desde el enlace que te llega al correo.</p>
                    <p>Después de cada atención, el veterinario deja sus observaciones en la ficha clínica. Tú las ves desde tu cuenta, junto con el historial completo de tu mascota.</p>
                    <ul class="lp-lista-reglas">
                        <li><strong>Agenda sin dobles reservas.</strong> El sistema calcula la duración de cada servicio y bloquea los horarios ocupados.</li>
                        <li><strong>Recordatorio 24 horas antes.</strong> Confirmas o cancelas con un clic, sin iniciar sesión.</li>
                        <li><strong>Ficha clínica por paciente.</strong> Atenciones, servicios y observaciones del veterinario en un solo lugar.</li>
                        <li><strong>Datos protegidos.</strong> Tratamos tu información según la Ley N° 21.719. <a href="privacidad.php">Leer la política</a>.</li>
                    </ul>
                </div>
            </div>
        </section>

        <?php if ($servicios): ?>
        <section class="lp-sec lp-sec-tinte" id="servicios">
            <div class="lp-wrap">
                <h2>Servicios</h2>
                <ul class="lp-servicios">
                    <?php foreach ($servicios as $s): $info = infoServicio($s['nombre_servicio']); ?>
                        <li>
                            <h3><?= $h($info['titulo']) ?></h3>
                            <p><?= $h($info['desc']) ?></p>
                            <span class="lp-duracion"><?= (int)$s['duracion_minutos'] ?> min</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
        <?php endif; ?>

        <section class="lp-sec" id="proceso">
            <div class="lp-wrap">
                <h2>Cómo agendar tu hora</h2>
                <ol class="lp-pasos">
                    <li><h3>Crea tu cuenta</h3><p>Regístrate con tu correo y los datos de tu mascota. Toma un par de minutos.</p></li>
                    <li><h3>Elige día y hora</h3><p>Selecciona el servicio, el veterinario o la veterinaria y un horario disponible.</p></li>
                    <li><h3>Confirma tu asistencia</h3><p>Un día antes te enviamos un correo con el enlace para confirmar o cancelar.</p></li>
                    <li><h3>Revisa la ficha</h3><p>Tras la atención, lee las observaciones del veterinario en el historial de tu mascota.</p></li>
                </ol>
            </div>
        </section>

        <?php if ($equipo): ?>
        <section class="lp-sec lp-sec-tinte" id="equipo">
            <div class="lp-wrap">
                <h2>Nuestro equipo</h2>
                <ul class="lp-equipo">
                    <?php foreach ($equipo as $e): ?>
                        <li>
                            <strong><?= $h($e['nombre']) ?></strong>
                            <span><?= $h($e['especialidad'] ?: 'Equipo veterinario') ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
        <?php endif; ?>

        <section class="lp-sec" id="ubicacion">
            <div class="lp-wrap lp-ubicacion">
                <div class="lp-info">
                    <h2>Dónde encontrarnos</h2>
                    <address>
                        <strong><?= $h($CLINICA['direccion']) ?></strong><br>
                        <?= $h($CLINICA['ciudad']) ?>, <?= $h($CLINICA['region']) ?>
                    </address>
                    <?php if ($CLINICA['telefono'] || $CLINICA['correo']): ?>
                        <p class="lp-contacto">
                            <?php if ($CLINICA['telefono']): ?><a href="tel:<?= $h(preg_replace('/[^+\d]/', '', $CLINICA['telefono'])) ?>"><?= $h($CLINICA['telefono']) ?></a><br><?php endif; ?>
                            <?php if ($CLINICA['correo']): ?><a href="mailto:<?= $h($CLINICA['correo']) ?>"><?= $h($CLINICA['correo']) ?></a><?php endif; ?>
                        </p>
                    <?php endif; ?>
                    <a class="lp-btn lp-btn-suave" href="https://www.google.com/maps/dir/?api=1&destination=<?= $mapaQ ?>" target="_blank" rel="noopener">Abrir en Google Maps</a>

                    <h3 class="lp-h3">Horario de atención</h3>
                    <table class="lp-horario">
                        <tbody>
                            <tr <?= $hoySemana >= 1 && $hoySemana <= 5 ? 'class="hoy" aria-current="date"' : '' ?>><th scope="row">Lunes a viernes</th><td>09:00–13:00 y 14:00–18:00</td></tr>
                            <tr <?= $hoySemana === 6 ? 'class="hoy" aria-current="date"' : '' ?>><th scope="row">Sábado</th><td>10:00–14:00</td></tr>
                            <tr <?= $hoySemana === 0 ? 'class="hoy" aria-current="date"' : '' ?>><th scope="row">Domingo</th><td>Cerrado</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="lp-mapa">
                    <iframe title="Mapa con la ubicación de la clínica" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                            src="https://www.google.com/maps?q=<?= $mapaQ ?>&output=embed"></iframe>
                </div>
            </div>
        </section>
    </main>

    <footer class="lp-pie">
        <div class="lp-wrap lp-pie-in">
            <span><?= $h($CLINICA['nombre']) ?> © <?= date('Y') ?></span>
            <span><a href="privacidad.php">Políticas de Privacidad (Ley N° 21.719)</a> · <a href="<?= $logueado ? $h(urlPanelPorRol($_SESSION['rol'] ?? '')) : 'login.php' ?>"><?= $logueado ? 'Mi panel' : 'Iniciar sesión' ?></a></span>
        </div>
    </footer>
</body>
</html>
