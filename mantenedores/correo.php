<?php
// Envío de correos y recordatorios de citas (A-02 / KAN-21).
// Orden de envío: 1) Brevo por API HTTPS (si hay $BREVO_API_KEY)  2) mail() de PHP como respaldo.
// La configuración vive en db_config.php (no se sube a Git).

function correoRemitente(): array {
    global $CORREO_REMITENTE, $CORREO_NOMBRE;
    return [
        $CORREO_REMITENTE ?? ('no-reply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost')),
        $CORREO_NOMBRE ?? 'Clínica VetAgenda',
    ];
}

/** @return array{0:bool,1:string} [éxito, detalle] */
function enviarCorreo(string $para, string $nombrePara, string $asunto, string $texto, string $html): array {
    global $BREVO_API_KEY;
    [$remitente, $nombreRemitente] = correoRemitente();

    if (!empty($BREVO_API_KEY) && function_exists('curl_init')) {
        $payload = json_encode([
            'sender'      => ['name' => $nombreRemitente, 'email' => $remitente],
            'to'          => [['email' => $para, 'name' => $nombrePara]],
            'subject'     => $asunto,
            'htmlContent' => $html,
            'textContent' => $texto,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . $BREVO_API_KEY,
            ],
        ]);
        $respuesta = curl_exec($ch);
        $codigo    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errorCurl = curl_error($ch);
        curl_close($ch);

        if ($codigo >= 200 && $codigo < 300) {
            return [true, 'Enviado con Brevo'];
        }
        $detalle = $errorCurl !== '' ? $errorCurl : substr((string)$respuesta, 0, 200);
        error_log("VetAgenda Brevo HTTP $codigo: $detalle");
        return [false, "Brevo respondió $codigo: $detalle"];
    }

    // Respaldo: mail() (en hosting gratuito suele ir a spam o estar bloqueado)
    $cabeceras = "From: =?UTF-8?B?" . base64_encode($nombreRemitente) . "?= <$remitente>\r\n"
               . "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
    $ok = @mail($para, '=?UTF-8?B?' . base64_encode($asunto) . '?=', $html, $cabeceras);
    return [$ok, $ok ? 'Enviado con mail()' : 'mail() no pudo entregar el correo (configure Brevo)'];
}

/** URL pública de la carpeta /gestores (para los enlaces de los correos). */
function urlBaseGestores(): string {
    global $SITIO_URL;
    if (!empty($SITIO_URL)) {
        return rtrim($SITIO_URL, '/') . '/gestores';
    }
    $esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    return $esquema . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
}

/**
 * Envía recordatorio a cada cita Pendiente de las próximas 24 h que aún no tenga uno enviado.
 * Los envíos fallidos se reintentan en la siguiente ejecución.
 * @return array<int,array<string,string>>
 */
function procesarRecordatorios(PDO $pdo): array {
    $desde = date('Y-m-d\TH:i');
    $hasta = date('Y-m-d\TH:i', strtotime('+24 hours'));

    $stmt = $pdo->prepare("
        SELECT c.id_cita, c.fecha_hora_inicio, c.tipo, m.nombre AS mascota, t.nombre AS tutor, t.correo
        FROM citas c
        JOIN mascotas m ON c.id_mascota = m.id_mascota
        JOIN tutores t ON m.id_tutor = t.id_tutor
        LEFT JOIN recordatorios r ON r.id_cita = c.id_cita AND r.estado_envio = 'Enviado'
        WHERE c.estado = 'Pendiente'
          AND r.id_recordatorio IS NULL
          AND c.fecha_hora_inicio >= ? AND c.fecha_hora_inicio <= ?
    ");
    $stmt->execute([$desde, $hasta]);

    $base = urlBaseGestores();
    $detalles = [];

    foreach ($stmt->fetchAll() as $p) {
        $token  = bin2hex(random_bytes(16));
        $enlace = $base . '/confirmar_cita_correo.php?token=' . $token;
        $cuando = date('d/m/Y \a \l\a\s H:i', strtotime($p['fecha_hora_inicio']));

        $asunto = 'Recordatorio de cita: ' . $p['mascota'] . ' - ' . $cuando;
        $texto  = "Hola {$p['tutor']},\n\n"
                . "Le recordamos la cita de {$p['mascota']} ({$p['tipo']}) el {$cuando}.\n\n"
                . "Para confirmar o cancelar su asistencia ingrese aquí:\n{$enlace}\n\n"
                . "Atentamente,\nClínica VetAgenda";
        $html = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;color:#1e3a5f">'
              . '<h2 style="color:#0284c7">Recordatorio de cita</h2>'
              . '<p>Hola <strong>' . htmlspecialchars($p['tutor']) . '</strong>,</p>'
              . '<p>Le recordamos la cita de <strong>' . htmlspecialchars($p['mascota']) . '</strong> ('
              . htmlspecialchars($p['tipo']) . ') el <strong>' . $cuando . '</strong>.</p>'
              . '<p><a href="' . htmlspecialchars($enlace) . '" style="display:inline-block;background:#0284c7;color:#fff;'
              . 'padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold">Confirmar o cancelar mi cita</a></p>'
              . '<p style="color:#64748b;font-size:13px">Si el botón no funciona, copie este enlace en su navegador:<br>'
              . htmlspecialchars($enlace) . '</p>'
              . '<p>Atentamente,<br>Clínica VetAgenda</p></div>';

        [$ok, $detalle] = enviarCorreo($p['correo'], $p['tutor'], $asunto, $texto, $html);
        $estado = $ok ? 'Enviado' : 'Fallido';

        // Un intento fallido anterior se reemplaza para permitir el reintento
        $pdo->prepare("DELETE FROM recordatorios WHERE id_cita = ? AND estado_envio != 'Enviado'")->execute([$p['id_cita']]);
        $pdo->prepare("INSERT INTO recordatorios (id_cita, fecha_envio, estado_envio, enlace, token) VALUES (?, ?, ?, ?, ?)")
            ->execute([$p['id_cita'], date('Y-m-d H:i:s'), $estado, $enlace, $token]);

        $detalles[] = [
            'tutor' => $p['tutor'], 'correo' => $p['correo'], 'mascota' => $p['mascota'],
            'estado' => $estado, 'detalle' => $detalle, 'enlace' => $enlace,
        ];
    }
    return $detalles;
}
