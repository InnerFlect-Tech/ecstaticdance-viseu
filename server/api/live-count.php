<?php
/* ============================================================
   live-count.php — Contagem pública da próxima edição
   GET /api/live-count.php
   Devolve só números e dados públicos do evento. Sem dados pessoais.
   going  = bilhetes pagos ou gratuitos + equipa (events.team_count)
   dinner_capacity = lugares de jantar (events.dinner_capacity, 40 por defeito)
   dinner = inscrições /links confirmadas com jantar (total > bilhete)
   ============================================================ */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/event-display.php';
require_once __DIR__ . '/link-common.php';

cors();
header('Cache-Control: public, max-age=20');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_err('Method not allowed', 405);
}

edv_events_ensure_display_columns(db());

$stmt = db()->prepare(
    'SELECT e.*,
            (SELECT COUNT(*) FROM tickets t
             WHERE t.event_id = e.id
               AND t.payment_status IN (\'paid\', \'free\')) AS tickets_sold
     FROM events e
     WHERE e.is_active = 1
       AND e.date >= ?
     ORDER BY e.date ASC
     LIMIT 1'
);
$stmt->execute([db_today_string()]);
$row = $stmt->fetch();

if (!$row) {
    json_ok(['event' => null]);
}

$ev = edv_event_public_payload($row);
$slug = (string) ($ev['slug'] ?? '');

$dinner = 0;
try {
    foreach (link_registrations_all() as $r) {
        if ((string) ($r['event_slug'] ?? '') !== $slug) {
            continue;
        }
        if (empty($r['confirmed_at']) && empty($r['ticket_id'])) {
            continue;
        }
        if ((float) ($r['total_euros'] ?? 0) - (float) ($r['ticket_euros'] ?? 0) >= 1) {
            $dinner++;
        }
    }
} catch (Throwable $e) {
    $dinner = null;
}

json_ok([
    'event' => [
        'title'      => (string) ($ev['title'] ?? ''),
        'date'       => (string) ($ev['date'] ?? ''),
        'location'   => (string) ($ev['location'] ?? ''),
        'doors_open' => $ev['doors_open_hm'] ?? null,
        'dance_start'=> $ev['dance_start_hm'] ?? null,
        'dance_end'  => $ev['dance_end_hm'] ?? null,
        'min_price'  => isset($ev['min_price']) ? (float) $ev['min_price'] : null,
    ],
    'capacity' => (int) ($ev['capacity'] ?? 0),
    'going'    => (int) ($ev['tickets_sold'] ?? 0) + edv_event_team_count($row),
    'dinner'   => $dinner,
    'dinner_capacity' => edv_event_dinner_capacity($row),
]);
