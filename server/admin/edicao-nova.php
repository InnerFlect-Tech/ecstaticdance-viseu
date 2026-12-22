<?php
declare(strict_types=1);

/**
 * Nova edição — um formulário por mês.
 * Cria o evento (fica o único activo para venda) e gera o calendário de
 * tarefas da campanha a partir da data (campaign-lib: edv_campaign_generate_for_event).
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../api/attendance.php';
require_once __DIR__ . '/../api/event-display.php';
require_once __DIR__ . '/campaign-lib.php';
require_admin_session();

function en_h(?string $value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function en_cut(string $value, int $max): string {
    return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
}

/** HH:MM ou HH:MM:SS → HH:MM:SS; vazio → null; inválido → false. */
function en_time(string $raw): string|false|null {
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $raw, $m)) {
        return false;
    }
    return sprintf('%s:%s:%s', $m[1], $m[2], $m[3] ?? '00');
}

function en_date_valid(string $d): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$y, $m, $dd] = array_map('intval', explode('-', $d));
    return checkdate($m, $dd, $y);
}

/** Valor em euros: vazio → null; inválido → false. */
function en_money(string $raw): float|false|null {
    $raw = str_replace(',', '.', trim($raw));
    if ($raw === '') {
        return null;
    }
    if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 1000) {
        return false;
    }
    return round((float) $raw, 2);
}

$pdo = db();
edv_attendance_ensure_schema($pdo);
edv_events_ensure_display_columns($pdo);
edv_campaign_ensure_schema($pdo);

$last = $pdo->query('SELECT * FROM events ORDER BY date DESC, id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
$eventCount = (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn();
$nextNumber = $eventCount + 1;
$today = db_today_string();

$hm = static fn ($v, string $def): string => ($v !== null && $v !== '') ? substr((string) $v, 0, 5) : $def;
$num = static fn ($v): string => ($v !== null && $v !== '') ? rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') : '';

// Valores por defeito (a partir da última edição). Lineup e descrição ficam vazios: mudam todos os meses.
$form = [
    'title' => sprintf('Ecstatic Dance Viseu #%02d', $nextNumber),
    'date' => '',
    'doors_open' => $hm($last['doors_open'] ?? null, '15:30'),
    'time_start' => $hm($last['time_start'] ?? null, '16:00'),
    'time_end' => $hm($last['time_end'] ?? null, '19:00'),
    'dance_start' => $hm($last['dance_start'] ?? null, ''),
    'dance_end' => $hm($last['dance_end'] ?? null, ''),
    'integration_time' => $hm($last['integration_time'] ?? null, ''),
    'location' => (string) ($last['location'] ?? ''),
    'location_url' => (string) ($last['location_url'] ?? ''),
    'capacity' => (string) (int) ($last['capacity'] ?? 60),
    'dinner_capacity' => (string) (($last['dinner_capacity'] ?? null) !== null ? (int) $last['dinner_capacity'] : EDV_DEFAULT_DINNER_CAPACITY),
    'team_count' => (string) (($last['team_count'] ?? null) !== null ? (int) $last['team_count'] : EDV_DEFAULT_TEAM_COUNT),
    'min_price' => $num($last['min_price'] ?? null),
    'returning_min_eur' => $num($last['returning_min_eur'] ?? null),
    'early_bird_min_eur' => $num($last['early_bird_min_eur'] ?? null),
    'early_bird_until' => '',
    'warmup_name' => '', 'warmup_instagram' => '',
    'dj_name' => '', 'dj_instagram' => '',
    'integration_name' => '', 'integration_instagram' => '',
    'description' => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($form) as $k) {
        if (isset($_POST[$k]) && is_string($_POST[$k])) {
            $form[$k] = trim($_POST[$k]);
        }
    }

    $title = en_cut($form['title'], 255);
    $date = $form['date'];
    if ($title === '') {
        $errors[] = 'Falta o título.';
    }
    if (!en_date_valid($date)) {
        $errors[] = 'Indica uma data válida.';
    } elseif ($date <= $today) {
        $errors[] = 'A data tem de ser depois de hoje.';
    } else {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM events WHERE date = ?');
        $dup->execute([$date]);
        if ((int) $dup->fetchColumn() > 0) {
            $errors[] = 'Já existe um evento nessa data. Edita-o em Eventos.';
        }
    }

    $times = [];
    $timeLabels = [
        'doors_open' => 'Abertura de portas', 'time_start' => 'Início', 'time_end' => 'Fim',
        'dance_start' => 'Dança — início', 'dance_end' => 'Dança — fim', 'integration_time' => 'Integração',
    ];
    foreach ($timeLabels as $k => $label) {
        $t = en_time($form[$k]);
        if ($t === false) {
            $errors[] = $label . ': hora inválida (HH:MM).';
        }
        $times[$k] = $t === false ? null : $t;
    }
    if ($times['time_start'] === null || $times['time_end'] === null) {
        $errors[] = 'Início e fim são obrigatórios.';
    }

    $capacity = (int) $form['capacity'];
    $teamCount = (int) $form['team_count'];
    $dinnerCap = (int) $form['dinner_capacity'];
    if ($capacity < 1 || $capacity > 2000) {
        $errors[] = 'Capacidade inválida.';
    }
    if ($teamCount < 0 || $teamCount >= max(1, $capacity)) {
        $errors[] = 'A equipa tem de ser menor do que a capacidade.';
    }
    if ($dinnerCap < 0 || $dinnerCap > 2000) {
        $errors[] = 'Lugares de jantar inválidos.';
    }

    $minPrice = en_money($form['min_price']);
    $returningMin = en_money($form['returning_min_eur']);
    $earlyMin = en_money($form['early_bird_min_eur']);
    if ($minPrice === false || $minPrice === null) {
        $errors[] = 'Preço standard em falta ou inválido.';
    }
    if ($returningMin === false || $earlyMin === false) {
        $errors[] = 'Preço de regresso ou early bird inválido.';
    }

    $earlyUntil = $form['early_bird_until'];
    if ($earlyUntil === '' && $earlyMin !== null && $earlyMin !== false && en_date_valid($date)) {
        $earlyUntil = (new DateTimeImmutable($date))->modify('-14 days')->format('Y-m-d');
    }
    if ($earlyUntil !== '' && (!en_date_valid($earlyUntil) || (en_date_valid($date) && $earlyUntil >= $date))) {
        $errors[] = 'Early bird até: tem de ser uma data antes do evento.';
    }

    $locationUrl = $form['location_url'];
    if ($locationUrl !== '' && !preg_match('#^https?://#i', $locationUrl)) {
        $errors[] = 'O link do local tem de começar por http:// ou https://.';
    }
    if ($form['location'] === '') {
        $errors[] = 'Falta o local.';
    }

    if ($errors === []) {
        $ig = static fn (string $v): ?string => $v !== '' ? en_cut(ltrim($v, '@'), 64) : null;
        $nm = static fn (string $v): ?string => $v !== '' ? en_cut($v, 255) : null;
        $type = in_array((string) ($last['type'] ?? 'paid'), ['paid', 'free'], true) ? (string) ($last['type'] ?? 'paid') : 'paid';

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare(
                'INSERT INTO events
                 (title, description, date, time_start, time_end, doors_open, dance_start, dance_end, integration_time,
                  location, location_url, type, capacity, team_count, dinner_capacity,
                  min_price, returning_min_eur, early_bird_min_eur, early_bird_until,
                  warmup_name, warmup_instagram, dj_name, dj_instagram, integration_name, integration_instagram,
                  is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
            );
            $ins->execute([
                $title,
                $form['description'] !== '' ? en_cut($form['description'], 2000) : null,
                $date,
                $times['time_start'], $times['time_end'], $times['doors_open'],
                $times['dance_start'], $times['dance_end'], $times['integration_time'],
                en_cut($form['location'], 255),
                $locationUrl !== '' ? en_cut($locationUrl, 512) : null,
                $type,
                $capacity, $teamCount, $dinnerCap,
                $minPrice, $returningMin, $earlyMin, $earlyUntil !== '' ? $earlyUntil : null,
                $nm($form['warmup_name']), $ig($form['warmup_instagram']),
                $nm($form['dj_name']), $ig($form['dj_instagram']),
                $nm($form['integration_name']), $ig($form['integration_instagram']),
                db_now_string(),
            ]);
            $newId = (int) $pdo->lastInsertId();
            if ($newId <= 0) {
                $q = $pdo->prepare('SELECT id FROM events WHERE date = ? ORDER BY id DESC LIMIT 1');
                $q->execute([$date]);
                $newId = (int) $q->fetchColumn();
            }
            // Só desliga edições activas que já passaram. A edição em venda (data >= hoje) continua activa
            // até ao dia dela: get-events / live-count mostram sempre a próxima activa (date >= hoje ASC).
            $pdo->prepare('UPDATE events SET is_active = 0 WHERE id <> ? AND is_active = 1 AND date < ?')->execute([$newId, $today]);

            $created = edv_campaign_generate_for_event($pdo, $newId, $date, [
                'warmup' => $form['warmup_name'],
                'dj' => $form['dj_name'],
                'integration' => $form['integration_name'],
                'dinner_capacity' => $dinnerCap,
                'early_bird_until' => $earlyUntil,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Não foi possível criar a edição: ' . $e->getMessage();
        }

        if ($errors === []) {
            $stillOn = $pdo->prepare('SELECT title, date FROM events WHERE id <> ? AND is_active = 1 AND date >= ? AND date < ? ORDER BY date ASC');
            $stillOn->execute([$newId, $today, $date]);
            $current = $stillOn->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $_SESSION['edv_flash'] = sprintf(
                '%s criada. %d tarefas no calendário, a partir de %s.',
                $title,
                $created,
                (new DateTimeImmutable($date))->modify('-30 days')->format('d/m')
            ) . ($current !== []
                ? sprintf(
                    ' %s continua à venda até %s; o site passa para a nova edição no dia seguinte.',
                    (string) $current[count($current) - 1]['title'],
                    date('d/m', strtotime((string) $current[count($current) - 1]['date']))
                )
                : ' Já está à venda.');
            header('Location: /admin/tasks.php?ed=' . $newId, true, 303);
            exit;
        }
    }
}

$lastHint = static fn (string $k): string => !empty($last[$k]) ? 'Última: ' . (string) $last[$k] : '';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex,nofollow" />
  <title>Nova edição — Admin</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root { --dark:#0E0B09; --dark-m:#1A1210; --dark-l:#2A1E1A; --bone:#F5EFE6; --gold:#D4A85A; --ok:#2d6a4f; --bad:#c45d4a; }
    body { background: var(--dark); color: var(--bone); font-family: Arial, sans-serif; font-size: 14px; }
    <?php require __DIR__ . '/_topbar-styles.php'; ?>
    .main { max-width: 860px; margin: 0 auto; padding: 1.2rem 1rem 2.5rem; }
    .head { margin-bottom: 1.2rem; }
    .head h1 { font-weight: 300; font-size: 1.5rem; }
    .head p { color: rgba(245,239,230,.55); font-size: .82rem; margin-top: .3rem; line-height: 1.5; }
    .errors { background: rgba(196,93,74,.16); border: 1px solid rgba(196,93,74,.4); padding: .65rem .85rem; margin-bottom: 1rem; border-radius: 8px; font-size: .82rem; line-height: 1.55; }
    fieldset { border: 0; border-top: 1px solid rgba(245,239,230,.1); padding: 1rem 0 .4rem; margin-top: .4rem; }
    legend { font-size: .68rem; letter-spacing: .14em; text-transform: uppercase; color: rgba(245,239,230,.5); padding-right: .6rem; }
    .form-grid { display: grid; grid-template-columns: 1fr; gap: .62rem; margin-top: .5rem; }
    @media (min-width: 640px) { .form-grid.cols2 { grid-template-columns: 1fr 1fr; } .form-grid.cols3 { grid-template-columns: 1fr 1fr 1fr; } }
    input, select, textarea { width: 100%; background: rgba(245,239,230,.06); border: 1px solid rgba(245,239,230,.16); color: var(--bone);
      padding: .5rem .58rem; font-size: .86rem; border-radius: 8px; font-family: inherit; }
    input:focus, textarea:focus { outline: none; border-color: rgba(212,168,90,.55); }
    textarea { min-height: 80px; resize: vertical; }
    .field label { display: block; font-size: .62rem; letter-spacing: .1em; text-transform: uppercase; color: rgba(245,239,230,.42); margin-bottom: .25rem; }
    .hint { font-size: .72rem; color: rgba(245,239,230,.4); margin-top: .2rem; }
    .actions { margin-top: 1.3rem; display: flex; gap: .8rem; align-items: center; flex-wrap: wrap; }
    .btn { border: 1px solid rgba(212,168,90,.5); background: rgba(212,168,90,.12); color: var(--gold); cursor: pointer;
      padding: .7rem 1.1rem; border-radius: 8px; font-size: .76rem; text-transform: uppercase; letter-spacing: .08em; }
    .btn:hover { background: rgba(212,168,90,.2); }
    .note { font-size: .76rem; color: rgba(245,239,230,.5); line-height: 1.5; }
  </style>
</head>
<body class="has-bottom-tabs">
<?php
$__adminNav = 'edition-new';
require __DIR__ . '/_topbar.php';
?>
<main class="main">
  <div class="head">
    <h1>Nova edição</h1>
    <p>Preenche a data e o lineup. O resto vem da última edição<?= !empty($last['title']) ? ' (' . en_h((string) $last['title']) . ')' : '' ?>.
      Ao criar, o calendário de tarefas e posts é gerado a partir da data. Se a edição deste mês ainda não aconteceu, continua à venda até ao dia dela; a nova aparece no site logo a seguir.</p>
  </div>

  <?php if ($errors !== []): ?>
    <div class="errors" role="alert"><?= implode('<br>', array_map('en_h', $errors)) ?></div>
  <?php endif; ?>

  <form method="post" action="/admin/edicao-nova.php" id="edition-form">
    <fieldset>
      <legend>Edição</legend>
      <div class="form-grid cols2">
        <div class="field">
          <label for="f-title">Título</label>
          <input id="f-title" type="text" name="title" value="<?= en_h($form['title']) ?>" required maxlength="255" />
        </div>
        <div class="field">
          <label for="f-date">Data</label>
          <input id="f-date" type="date" name="date" value="<?= en_h($form['date']) ?>" min="<?= en_h((new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d')) ?>" required />
        </div>
      </div>
      <div class="form-grid cols3">
        <div class="field">
          <label for="f-doors">Abertura de portas</label>
          <input id="f-doors" type="time" name="doors_open" value="<?= en_h($form['doors_open']) ?>" />
        </div>
        <div class="field">
          <label for="f-start">Início (warm-up)</label>
          <input id="f-start" type="time" name="time_start" value="<?= en_h($form['time_start']) ?>" required />
        </div>
        <div class="field">
          <label for="f-end">Fim (chá e convívio)</label>
          <input id="f-end" type="time" name="time_end" value="<?= en_h($form['time_end']) ?>" required />
        </div>
        <div class="field">
          <label for="f-ds">Dança — início</label>
          <input id="f-ds" type="time" name="dance_start" value="<?= en_h($form['dance_start']) ?>" />
        </div>
        <div class="field">
          <label for="f-de">Dança — fim</label>
          <input id="f-de" type="time" name="dance_end" value="<?= en_h($form['dance_end']) ?>" />
        </div>
        <div class="field">
          <label for="f-it">Integração</label>
          <input id="f-it" type="time" name="integration_time" value="<?= en_h($form['integration_time']) ?>" />
        </div>
      </div>
      <div class="form-grid cols2">
        <div class="field">
          <label for="f-loc">Local</label>
          <input id="f-loc" type="text" name="location" value="<?= en_h($form['location']) ?>" required maxlength="255" />
        </div>
        <div class="field">
          <label for="f-locurl">Link do local (opcional)</label>
          <input id="f-locurl" type="url" name="location_url" value="<?= en_h($form['location_url']) ?>" placeholder="https://" />
        </div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Lugares</legend>
      <div class="form-grid cols3">
        <div class="field">
          <label for="f-cap">Capacidade da sala</label>
          <input id="f-cap" type="number" min="1" name="capacity" value="<?= en_h($form['capacity']) ?>" required />
        </div>
        <div class="field">
          <label for="f-team">Equipa que vai sempre</label>
          <input id="f-team" type="number" min="0" name="team_count" value="<?= en_h($form['team_count']) ?>" />
          <p class="hint">Conta como presença, sem bilhete.</p>
        </div>
        <div class="field">
          <label for="f-dinner">Lugares de jantar</label>
          <input id="f-dinner" type="number" min="0" name="dinner_capacity" value="<?= en_h($form['dinner_capacity']) ?>" />
        </div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Preços (€)</legend>
      <div class="form-grid cols2">
        <div class="field">
          <label for="f-min">Standard</label>
          <input id="f-min" type="number" min="0" step="0.01" name="min_price" value="<?= en_h($form['min_price']) ?>" required />
        </div>
        <div class="field">
          <label for="f-ret">Regresso</label>
          <input id="f-ret" type="number" min="0" step="0.01" name="returning_min_eur" value="<?= en_h($form['returning_min_eur']) ?>" placeholder="15 (predefinição)" />
        </div>
        <div class="field">
          <label for="f-eb">Early bird</label>
          <input id="f-eb" type="number" min="0" step="0.01" name="early_bird_min_eur" value="<?= en_h($form['early_bird_min_eur']) ?>" placeholder="Vazio = sem early bird" />
        </div>
        <div class="field">
          <label for="f-ebu">Early bird até (inclusivo)</label>
          <input id="f-ebu" type="date" name="early_bird_until" value="<?= en_h($form['early_bird_until']) ?>" />
          <p class="hint">Por defeito, 14 dias antes.</p>
        </div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Lineup</legend>
      <div class="form-grid cols2">
        <div class="field">
          <label for="f-wn">Warm-up</label>
          <input id="f-wn" type="text" name="warmup_name" value="<?= en_h($form['warmup_name']) ?>" placeholder="<?= en_h($lastHint('warmup_name') ?: 'Vazio = a anunciar') ?>" />
        </div>
        <div class="field">
          <label for="f-wi">Instagram warm-up (sem @)</label>
          <input id="f-wi" type="text" name="warmup_instagram" value="<?= en_h($form['warmup_instagram']) ?>" />
        </div>
        <div class="field">
          <label for="f-dn">DJ</label>
          <input id="f-dn" type="text" name="dj_name" value="<?= en_h($form['dj_name']) ?>" placeholder="<?= en_h($lastHint('dj_name') ?: 'Vazio = a anunciar') ?>" />
        </div>
        <div class="field">
          <label for="f-di">Instagram DJ (sem @)</label>
          <input id="f-di" type="text" name="dj_instagram" value="<?= en_h($form['dj_instagram']) ?>" />
        </div>
        <div class="field">
          <label for="f-in">Integração</label>
          <input id="f-in" type="text" name="integration_name" value="<?= en_h($form['integration_name']) ?>" placeholder="<?= en_h($lastHint('integration_name') ?: 'Vazio = a anunciar') ?>" />
        </div>
        <div class="field">
          <label for="f-ii">Instagram integração (sem @)</label>
          <input id="f-ii" type="text" name="integration_instagram" value="<?= en_h($form['integration_instagram']) ?>" />
        </div>
      </div>
      <div class="field" style="margin-top:.62rem;">
        <label for="f-desc">Descrição curta</label>
        <textarea id="f-desc" name="description" maxlength="2000" placeholder="Uma ou duas frases para o topo do /links."><?= en_h($form['description']) ?></textarea>
      </div>
    </fieldset>

    <div class="actions">
      <button class="btn" type="submit">Criar edição e tarefas</button>
      <span class="note">Podes afinar tudo depois em Eventos e Tarefas.</span>
    </div>
  </form>
</main>
<script>
  (function () {
    var date = document.getElementById('f-date');
    var until = document.getElementById('f-ebu');
    var touched = until.value !== '';
    until.addEventListener('input', function () { touched = true; });
    date.addEventListener('change', function () {
      if (touched || !date.value) return;
      var d = new Date(date.value + 'T12:00:00');
      d.setDate(d.getDate() - 14);
      until.value = d.toISOString().slice(0, 10);
    });
  })();
</script>
</body>
</html>
