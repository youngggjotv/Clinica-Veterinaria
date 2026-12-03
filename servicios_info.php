<?php
function infoServicio(string $nombre): array {
    $mapa = [
        'consulta general' => [
            'titulo' => 'Medicina general',
            'icono'  => '🩺',
            'desc'   => 'Evaluación completa de tu mascota: revisión física, control de peso, diagnóstico de molestias y plan de tratamiento. Ideal para chequeos de rutina o cuando notas síntomas.',
        ],
        'vacunación' => [
            'titulo' => 'Vacunación',
            'icono'  => '💉',
            'desc'   => 'Esquema de vacunas según la especie y la edad de tu mascota, incluyendo refuerzos, con registro de cada dosis para mantener su protección al día.',
        ],
        'control' => [
            'titulo' => 'Control',
            'icono'  => '📋',
            'desc'   => 'Seguimiento breve de tratamientos, recuperaciones o condiciones ya diagnosticadas, para verificar la evolución y ajustar indicaciones.',
        ],
        'cirugía menor' => [
            'titulo' => 'Cirugía menor',
            'icono'  => '🏥',
            'desc'   => 'Procedimientos quirúrgicos ambulatorios de baja complejidad, con evaluación previa e indicaciones de cuidado posteriores.',
        ],
    ];
    $clave = function_exists('mb_strtolower') ? mb_strtolower(trim($nombre), 'UTF-8') : strtolower(trim($nombre));
    return $mapa[$clave] ?? [
        'titulo' => $nombre,
        'icono'  => '🐾',
        'desc'   => 'Servicio de la clínica. Agenda tu hora y nuestro equipo te atenderá.',
    ];
}
