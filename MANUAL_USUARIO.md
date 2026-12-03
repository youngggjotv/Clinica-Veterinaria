# Manual de Usuario — Sistema Web VetAgenda

## 1. Acceso y Roles del Sistema
La entrada al sitio es la página pública `quienes_somos.php` (descripción, servicios, equipo, horario y ubicación). El botón **Iniciar sesión**, arriba a la derecha, lleva a `login.php`, que redirige a cada usuario a su panel según su rol:
* **Recepcionista:** Gestiona tutores y mascotas, agenda citas validando horarios hábiles, consulta la agenda diaria y despacha recordatorios.
* **Veterinario:** Entra con el usuario y la contraseña que le asigna Administración (`mantenedores/veterinarios.php`). En `menu_veterinario.php` ve su agenda de hoy; en `veterinario/mis_citas.php` todas sus citas (próximas, de hoy y anteriores); en `veterinario/atencion.php` registra las **observaciones** de la atención y marca la cita como *Atendida* o *No asistió*; y puede consultar el historial clínico de cualquier paciente. Solo puede editar observaciones de sus propias citas, desde el día de la cita y mientras no esté cancelada.
* **Administrador:** Además de los reportes, crea doctores y gestiona su usuario y contraseña.
* **Tutor (Cliente):** Puede crear su cuenta en `registro.php` aceptando las Políticas de Privacidad, revisar sus mascotas/citas en `menu_cliente.php` o confirmar/cancelar directamente desde el enlace recibido en su correo.

## 2. Flujos Principales
1. **Registro de Tutor y Mascota (`mantenedores/tutores.php` / `registro.php`):** Exige consentimiento explícito (Ley 21.719), teléfono de 8 a 15 dígitos y correo único. Permite editar o suprimir datos.
2. **Agendamiento de Citas (`gestores/gestionar_citas.php`):** Calcula automáticamente la hora de término según la duración del servicio (`servicios.duracion_minutos`), bloquea domingos, horarios no hábiles (Lun–Vie 09:00–13:00 / 14:00–18:00; Sáb 10:00–14:00) y evita solapamientos por veterinario.
3. **Agenda Diaria y Estados (`reportes/agenda_diaria.php`):** Filtra citas por fecha, veterinario y estado (`Pendiente`, `Confirmada`, `Cancelada`). Cancelar libera el bloque horario de inmediato e impide reconfirmar citas canceladas.
4. **Historial por Paciente (`reportes/historial_paciente.php`):** Muestra todas las atenciones históricas de una mascota ordenadas cronológicamente, con el veterinario y las observaciones clínicas de cada una. El tutor ve el historial de sus propias mascotas.
5. **Recordatorios por Correo (`gestores/enviar_recordatorios.php`):** Genera enlaces únicos (`confirmar_cita_correo.php`) para que el tutor confirme o cancele 24 horas antes sin necesidad de iniciar sesión.
