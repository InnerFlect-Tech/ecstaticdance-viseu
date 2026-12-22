<?php
/* POST /api/save-link-booking.php
 * Passo 1: grava pedido (link_registrations) e devolve id + payment_ref. */

declare(strict_types=1);

require_once __DIR__ . '/link-common.php';
require_once __DIR__ . '/discount-codes.php';

link_api_cors();
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    link_json_err('Method not allowed', 405);
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) {
    link_json_err('JSON inválido.');
}

$name          = link_sanitise((string)($body['name'] ?? ''), 255);
$email         = link_sanitise((string)($body['email'] ?? ''), 255);
$phone         = link_sanitise((string)($body['phone'] ?? ''), 40);
$ticket_euros  = (float)($body['ticket_euros'] ?? 0);
$total_euros   = (float)($body['total_euros'] ?? 0);
$dinner_note   = link_sanitise((string)($body['dinner_note'] ?? ''), 64);
$payment_method = link_sanitise((string)($body['payment_method'] ?? ''), 20);
$heard_from    = link_sanitise((string)($body['heard_from'] ?? ''), 32);
$heard_other   = link_sanitise((string)($body['heard_other'] ?? ''), 255);
$event_slug    = link_sanitise((string)($body['event_slug'] ?? ''), 64);
$promo_code    = edv_normalize_promo_code((string)($body['promo_code'] ?? ''));

if (!preg_match('/^edv-\d{4}-\d{2}-\d{2}$/', $event_slug)) {
    // Sem slug válido do cliente: usar sempre o evento activo (nunca uma data fixa).
    require_once __DIR__ . '/helpers.php';
    require_once __DIR__ . '/event-display.php';
    try {
        $event_slug = edv_active_event_slug(db()) ?? '';
    } catch (Throwable) {
        $event_slug = '';
    }
    if ($event_slug === '') {
        link_json_err('Não há evento activo para reservas.', 409);
    }
}

$allowed_m = ['mbway', 'transfer', 'revolut'];
$allowed_h = ['instagram', 'facebook', 'friends', 'mailing', 'whatsapp', 'telegram', 'other'];

if ($name === '' || $email === '' || $phone === '') {
    link_json_err('Nome, email e telemóvel são obrigatórios.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    link_json_err('Email inválido.');
}
if (!in_array($payment_method, $allowed_m, true)) {
    link_json_err('Método de pagamento inválido.');
}
if (!in_array($heard_from, $allowed_h, true)) {
    link_json_err('Indica como tiveste conhecimento do evento.');
}
if ($heard_from === 'other' && $heard_other === '') {
    link_json_err('Especifica em «Outro» como tiveste conhecimento.');
}
if ($ticket_euros < 0 || $total_euros < 0) {
    link_json_err('Valores inválidos.');
}
$eventIdForPricing = link_resolve_event_id_from_slug($event_slug) ?? 0;
$promoArg = $promo_code !== '' ? $promo_code : null;
$tmin = link_ticket_min_eur($email, $eventIdForPricing > 0 ? $eventIdForPricing : null, $promoArg);
$tmax = link_ticket_max_eur();
if ($promoArg !== null) {
    $tier = edv_ticket_price_tier($email, $eventIdForPricing > 0 ? $eventIdForPricing : null, null, null, $promoArg);
    if ($tier !== 'discount_code') {
        link_json_err('Código de desconto inválido ou expirado.', 400);
    }
}
if ($ticket_euros < $tmin - 0.001 || $ticket_euros > $tmax + 0.001) {
    link_json_err(
        sprintf('Valor do bilhete fora do intervalo (€%d–€%d).', (int) $tmin, (int) $tmax),
        400
    );
}

$backend = link_registration_backend();

$pdo = null;
if ($backend !== 'json') {
    try {
        $pdo = link_api_db();
    } catch (Throwable $e) {
        link_json_err('Base de dados: ' . $e->getMessage(), 500);
    }
}

$now   = link_sql_now();
$done  = false;
$lastE = null;
$ref   = '';
$id    = '';

if ($backend === 'json') {
    $existing = link_json_find_open_registration($email, $event_slug);
    if (is_array($existing) && !empty($existing['id']) && !empty($existing['payment_ref'])) {
        $id = (string)$existing['id'];
        $ref = (string)$existing['payment_ref'];
        $patch = [
            'name'            => $name,
            'email'           => $email,
            'phone'           => $phone,
            'ticket_euros'    => $ticket_euros,
            'dinner_note'     => $dinner_note,
            'total_euros'     => $total_euros,
            'payment_method'  => $payment_method,
            'heard_from'      => $heard_from,
            'heard_other'     => $heard_other === '' ? null : $heard_other,
            'step1_at'        => $now,
            'step2_type'      => null,
            'proof_relpath'   => null,
            'proof_mime'      => null,
            'step2_at'        => null,
            'updated_at'      => $now,
            'promo_code'      => $promoArg,
        ];
        if (!link_json_patch_registration($id, $patch)) {
            link_json_err('Não foi possível actualizar o registo em aberto.', 500);
        }
        $done = true;
    }
} elseif ($pdo instanceof PDO) {
    $q = $pdo->prepare(
        'SELECT id, payment_ref
         FROM link_registrations
         WHERE email = ? AND event_slug = ? AND step2_at IS NULL
         ORDER BY step1_at DESC
         LIMIT 1'
    );
    $q->execute([$email, $event_slug]);
    $existing = $q->fetch(PDO::FETCH_ASSOC);
    if (is_array($existing) && !empty($existing['id']) && !empty($existing['payment_ref'])) {
        $id = (string)$existing['id'];
        $ref = (string)$existing['payment_ref'];
        $u = $pdo->prepare(
            'UPDATE link_registrations SET
                name = ?,
                email = ?,
                phone = ?,
                ticket_euros = ?,
                dinner_note = ?,
                total_euros = ?,
                payment_method = ?,
                heard_from = ?,
                heard_other = ?,
                step1_at = ?,
                step2_type = NULL,
                proof_relpath = NULL,
                proof_mime = NULL,
                step2_at = NULL,
                updated_at = ?,
                promo_code = ?
             WHERE id = ?'
        );
        $u->execute([
            $name,
            $email,
            $phone,
            $ticket_euros,
            $dinner_note,
            $total_euros,
            $payment_method,
            $heard_from,
            $heard_other === '' ? null : $heard_other,
            $now,
            $now,
            $promoArg,
            $id,
        ]);
        $done = true;
    }
}

for ($tries = 0; $tries < 6 && !$done; $tries++) {
    $id  = link_uuid_v4();
    $ref = link_generate_payment_ref();
    if ($backend === 'json') {
        $payload = [
            'id'              => $id,
            'payment_ref'     => $ref,
            'event_slug'      => $event_slug,
            'name'            => $name,
            'email'           => $email,
            'phone'           => $phone,
            'ticket_euros'    => $ticket_euros,
            'dinner_note'     => $dinner_note,
            'total_euros'     => $total_euros,
            'payment_method'  => $payment_method,
            'heard_from'      => $heard_from,
            'heard_other'     => $heard_other === '' ? null : $heard_other,
            'step1_at'        => $now,
            'step2_type'      => null,
            'proof_relpath'   => null,
            'proof_mime'      => null,
            'step2_at'        => null,
            'created_at'      => $now,
            'updated_at'      => $now,
            'promo_code'      => $promoArg,
        ];
        try {
            link_json_insert_registration($payload);
            $done = true;
        } catch (RuntimeException $e) {
            $lastE = $e;
            if ($e->getMessage() === 'duplicate_key') {
                continue;
            }
            link_json_err('Erro a gravar: ' . $e->getMessage(), 500);
        }
    } elseif (!$pdo instanceof PDO) {
        link_json_err('Base de dados em falta.', 500);
    } else {
        try {
            $st = $pdo->prepare(
                'INSERT INTO link_registrations
                 (id, payment_ref, event_slug, name, email, phone, ticket_euros, dinner_note, total_euros, payment_method, heard_from, heard_other, promo_code, step1_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([
                $id,
                $ref,
                $event_slug,
                $name,
                $email,
                $phone,
                $ticket_euros,
                $dinner_note,
                $total_euros,
                $payment_method,
                $heard_from,
                $heard_other === '' ? null : $heard_other,
                $promoArg,
                $now,
                $now,
                $now,
            ]);
            $done = true;
        } catch (PDOException $e) {
            $lastE = $e;
            if (
                str_contains($e->getMessage(), '1062')
                || str_contains($e->getMessage(), 'Duplicate')
                || str_contains($e->getMessage(), 'UNIQUE constraint')
            ) {
                continue;
            }
            link_json_err('Erro a gravar: ' . $e->getMessage(), 500);
        }
    }
}
if (!$done) {
    link_json_err('Não foi possível gravar. Tenta outra vez. ' . ($lastE?->getMessage() ?? ''), 500);
}

$label_h = match ($heard_from) {
    'instagram' => 'Instagram',
    'facebook'  => 'Facebook',
    'friends'   => 'Amigos / Friends',
    'mailing'   => 'Mailing list',
    'whatsapp'  => 'WhatsApp',
    'telegram'  => 'Telegram',
    'other'     => 'Outro: ' . $heard_other,
    default     => $heard_from,
};

$email_body = "Passo 1 — pedido (links)\n\n"
    . "Ref: $ref\nID: $id\n"
    . "Evento: $event_slug\n"
    . "Nome: $name\nEmail: $email\nTel: $phone\n"
    . "Bilhete: €" . number_format($ticket_euros, 2, ',', ' ') . "\n"
    . "Jantar: $dinner_note\n"
    . "Total: €" . number_format($total_euros, 2, ',', ' ') . "\n"
    . "Pagamento (preferência): $payment_method\n"
    . "Como conheceu: $label_h\n";

link_notify_team("Pedido $ref — passo 1", $email_body);

link_json_ok([
    'registration_id' => $id,
    'payment_ref'     => $ref,
]);
