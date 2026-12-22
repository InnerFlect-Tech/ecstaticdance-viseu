<?php
declare(strict_types=1);
/**
 * Admin navigation — 4 áreas + Definições, mesmo menu em todas as páginas.
 *
 *   Edição   Nova edição · Eventos · Tarefas · Promoção
 *   Pessoas  Reservas · Participantes · Códigos
 *   Porta    Scan QR · Presenças · Bilhetes
 *   Contas   Custos · Analytics (quando activo)
 *   Definições (canto): Exportar · Importar · Sair
 *
 * Desktop: as 4 áreas no topo + segunda linha com as páginas da área activa.
 * Mobile: segunda linha no topo (deslizável) + barra inferior com as 4 áreas e Scan ao centro.
 *
 * Opcional antes do include:
 *   $__adminNav          'edition-new' | 'events' | 'tasks' | 'promotion' | 'links' | 'participants' | 'codes'
 *                        | 'scan' | 'attendance' | 'tickets' | 'costs' | 'analytics' | 'settings'
 *   $__exportEventId     int|null  (reservado)
 *   $__secondaryCsvHref  string|null  (reservado)
 *   $__hideDbBackup      bool (esconde Exportar/Importar)
 */
$__adminNav         = $__adminNav ?? 'tickets';
$__exportEventId    = $__exportEventId ?? null;
$__secondaryCsvHref = $__secondaryCsvHref ?? null;
$__hideDbBackup     = $__hideDbBackup ?? false;
$__showAnalytics    = admin_analytics_enabled();

$iChart  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>';
$iCosts  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/><circle cx="8" cy="6" r="1.5"/><circle cx="16" cy="12" r="1.5"/><circle cx="11" cy="18" r="1.5"/></svg>';
$iEvents = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg>';
$iTicket = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/></svg>';
$iLink   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>';
$iScan   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg>';
$iPeople = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
$iCodes  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6"/><path d="M12 12V4"/><path d="M8 8l4-4 4 4"/></svg>';
$iTask   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>';
$iPromo  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l18-5v12L3 14z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>';
$iBackup = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/></svg>';
$iImport = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>';
$iLogout = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';

$__navGroups = [
    'edicao' => [
        'label' => 'Edição',
        'icon'  => $iEvents,
        'items' => [
            ['edition-new', '/admin/edicao-nova.php', 'Nova edição'],
            ['events', '/admin/events.php', 'Eventos'],
            ['tasks', '/admin/tasks.php', 'Tarefas'],
            ['promotion', '/admin/promotion.php', 'Promoção'],
        ],
    ],
    'pessoas' => [
        'label' => 'Pessoas',
        'icon'  => $iPeople,
        'items' => [
            ['links', '/admin/link-bookings.php', 'Reservas'],
            ['participants', '/admin/participants.php', 'Participantes'],
            ['codes', '/admin/discount-codes.php', 'Códigos'],
        ],
    ],
    'porta' => [
        'label' => 'Porta',
        'icon'  => $iTicket,
        'items' => [
            ['scan', '/admin/scan.php', 'Scan QR'],
            ['attendance', '/admin/attendance.php', 'Presenças'],
            ['tickets', '/admin/', 'Bilhetes'],
        ],
    ],
    'contas' => [
        'label' => 'Contas',
        'icon'  => $iCosts,
        'items' => array_values(array_filter([
            ['costs', '/admin/costs.php', 'Custos'],
            $__showAnalytics ? ['analytics', '/admin/analytics.php', 'Analytics'] : null,
        ])),
    ],
];
// Entrada de cada área: Edição abre Tarefas (o dia-a-dia), as outras a primeira página.
$__navEntry = ['edicao' => '/admin/tasks.php', 'pessoas' => '/admin/link-bookings.php', 'porta' => '/admin/', 'contas' => '/admin/costs.php'];

$__activeGroup = null;
foreach ($__navGroups as $__gk => $__g) {
    foreach ($__g['items'] as $__it) {
        if ($__it[0] === $__adminNav) {
            $__activeGroup = $__gk;
            break 2;
        }
    }
}
$__isSettings = $__adminNav === 'settings';
$__h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!-- ══════════ TOP BAR ══════════ -->
<header class="admin-nav">
<div class="topbar">

  <a class="topbar-brand" href="/admin/tasks.php" aria-label="Ecstatic Dance Viseu Admin">EDV — Admin</a>

  <!-- Desktop: as 4 áreas -->
  <nav class="topbar-nav" aria-label="Áreas">
    <?php foreach ($__navGroups as $__gk => $__g): ?>
      <a href="<?= $__h($__navEntry[$__gk]) ?>"
         class="tb-btn tb-pill<?= $__activeGroup === $__gk ? ' is-active' : '' ?>">
        <?= $__g['icon'] ?> <?= $__h($__g['label']) ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="topbar-ctx">
    <a href="/admin/scan.php"
       class="tb-btn tb-scan-fab tb-scan-nav<?= $__adminNav === 'scan' ? ' is-active' : '' ?>"
       <?= $__adminNav === 'scan' ? 'aria-current="page"' : '' ?>
       aria-label="Scanner QR">
      <?= $iScan ?>
      <span class="tb-scan-label">Scan QR</span>
    </a>

    <details class="tb-settings<?= $__isSettings ? ' is-active' : '' ?>">
      <summary class="tb-btn tb-icon-btn" aria-label="Definições" title="Definições">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
        <span class="tb-settings-label">Definições</span>
      </summary>
      <div class="tb-menu" role="menu">
        <?php if (!$__hideDbBackup): ?>
          <a href="/admin/export-database.php" role="menuitem" title="Descarregar backup SQL"><?= $iBackup ?> Exportar backup</a>
          <a href="/admin/import-database.php" role="menuitem" title="Restaurar backup SQL ou SQLite"><?= $iImport ?> Importar backup</a>
        <?php endif; ?>
        <a href="/admin/logout.php" role="menuitem"><?= $iLogout ?> Sair</a>
      </div>
    </details>
  </div>
</div>

<?php if ($__activeGroup !== null): ?>
<!-- Páginas da área activa (desktop e mobile) -->
<nav class="subnav" aria-label="<?= $__h($__navGroups[$__activeGroup]['label']) ?>">
  <?php foreach ($__navGroups[$__activeGroup]['items'] as [$__key, $__href, $__label]): ?>
    <a href="<?= $__h($__href) ?>"
       class="subnav-link<?= $__key === $__adminNav ? ' is-active' : '' ?>"
       <?= $__key === $__adminNav ? 'aria-current="page"' : '' ?>><?= $__h($__label) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
</header>

<!-- Mobile: 4 áreas + Scan ao centro -->
<nav class="bottom-tabs" aria-label="Navegação principal">
  <?php
  $__tabOrder = ['edicao', 'pessoas', '__scan', 'porta', 'contas'];
  foreach ($__tabOrder as $__gk):
      if ($__gk === '__scan'): ?>
    <a href="/admin/scan.php"
       class="btab btab-scan<?= $__adminNav === 'scan' ? ' is-active' : '' ?>"
       <?= $__adminNav === 'scan' ? 'aria-current="page"' : '' ?>
       aria-label="Scanner QR">
      <span class="btab-icon-wrap"><?= $iScan ?></span>
      <span class="btab-label btab-scan-sub">Scan</span>
    </a>
  <?php else: $__g = $__navGroups[$__gk]; ?>
    <a href="<?= $__h($__navEntry[$__gk]) ?>"
       class="btab<?= $__activeGroup === $__gk && $__adminNav !== 'scan' ? ' is-active' : '' ?>">
      <?= $__g['icon'] ?>
      <span class="btab-label"><?= $__h($__g['label']) ?></span>
    </a>
  <?php endif; endforeach; ?>
</nav>
