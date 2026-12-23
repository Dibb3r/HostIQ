<?php

declare(strict_types=1);

/**
 * @param list<array{id:int,name:string}> $rooms
 * @param list<array<string,mixed>> $zones Zone magazzino (kind=warehouse)
 * @param list<array<string,mixed>> $offices Uffici configurati
 * @param array<string,mixed> $preset
 * @param list<array<string,mixed>> $cantiereZones Zone cantiere (kind=cantiere)
 */
function accRenderVisitForm(
    string $action,
    array $rooms,
    array $zones,
    array $preset = [],
    string $gateToken = '',
    bool $csrf = false,
    string $submit = 'Registra ingresso',
    bool $lockName = false,
    bool $lockHost = false,
    bool $hideCategory = false,
    array $offices = [],
    array $cantiereZones = []
): void {
    $category = (string) ($preset['category'] ?? 'visitor');
    if (!in_array($category, ['visitor', 'consultant', 'employee', 'supplier', 'client'], true)) {
        $category = 'visitor';
    }
    $areaIn = (string) ($preset['area'] ?? 'office');
    $area = in_array($areaIn, ['office', 'warehouse', 'cantiere'], true) ? $areaIn : 'office';
    $placeRef = trim((string) ($preset['place_ref'] ?? ''));
    if ($placeRef === '' && $area === 'office') {
        $placeRef = accOfficePlaceRefFromVisit($preset);
    }
    $hasOfficePlaces = $rooms || $offices;
    $hasWarehouse = $zones !== [];
    $hasCantiere = $cantiereZones !== [];
    $areaChoices = [];
    if ($hasOfficePlaces || (!$hasOfficePlaces && !$hasWarehouse && !$hasCantiere)) {
        $areaChoices[] = 'office';
    }
    if ($hasWarehouse) {
        $areaChoices[] = 'warehouse';
    }
    if ($hasCantiere) {
        $areaChoices[] = 'cantiere';
    }
    if (!in_array($area, $areaChoices, true)) {
        $area = $areaChoices[0];
    }
    $showOffice = in_array('office', $areaChoices, true);
    $maskHost = $gateToken !== '';
    $hostEmail = trim((string) ($preset['host_email'] ?? ''));
    $hostPhone = trim((string) ($preset['host_phone'] ?? ''));
    $hostContactsLocked = $maskHost && ($hostEmail !== '' || $hostPhone !== '');
    ?>
<form class="stack" method="post" action="<?php echo e($action); ?>">
    <?php if ($csrf): ?>
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <?php endif; ?>
    <?php if ($gateToken !== ''): ?>
        <input type="hidden" name="g" value="<?php echo e($gateToken); ?>">
    <?php endif; ?>
    <?php if (!empty($preset['badge_token'])): ?>
        <input type="hidden" name="badge_token" value="<?php echo e((string) $preset['badge_token']); ?>">
    <?php endif; ?>
    <?php if (!empty($preset['relocate'])): ?>
        <input type="hidden" name="relocate" value="1">
    <?php endif; ?>
    <?php if ($hideCategory): ?>
        <input type="hidden" name="category" value="<?php echo e($category); ?>">
    <?php endif; ?>

    <div class="grid-2">
        <label>Nome e cognome<?php echo hqFieldHelp('Nome e cognome dell’ospite / titolare del badge.'); ?>
            <input name="visitor_name" required maxlength="160" autocomplete="name" value="<?php echo e((string) ($preset['visitor_name'] ?? '')); ?>" <?php echo $lockName ? 'readonly' : ''; ?>>
        </label>
        <label>Azienda<?php echo hqFieldHelp('Azienda o ente di appartenenza (opzionale).'); ?>
            <input name="company" maxlength="160" autocomplete="organization" value="<?php echo e((string) ($preset['company'] ?? '')); ?>" <?php echo $lockName ? 'readonly' : ''; ?>>
        </label>
        <?php if (!$lockName): ?>
            <label>Email<?php echo hqFieldHelp('Email dell’ospite, usata per comunicazioni e inviti.'); ?>
                <input name="visitor_email" type="email" maxlength="190" autocomplete="email" value="<?php echo e((string) ($preset['visitor_email'] ?? '')); ?>">
            </label>
            <label>Telefono<?php echo hqFieldHelp('Telefono di contatto dell’ospite.'); ?>
                <input name="visitor_phone" type="tel" maxlength="60" autocomplete="tel" value="<?php echo e((string) ($preset['visitor_phone'] ?? '')); ?>">
            </label>
        <?php else: ?>
            <input type="hidden" name="visitor_email" value="<?php echo e((string) ($preset['visitor_email'] ?? '')); ?>">
            <input type="hidden" name="visitor_phone" value="<?php echo e((string) ($preset['visitor_phone'] ?? '')); ?>">
        <?php endif; ?>
    </div>

    <?php if (!$hideCategory): ?>
    <fieldset>
        <legend>Tipo di badge</legend>
        <div class="choices">
            <label class="choice"><input type="radio" name="category" value="visitor" <?php echo $category === 'visitor' ? 'checked' : ''; ?>><span><strong>Visitatore</strong><small>Badge da riconsegnare all'uscita</small></span></label>
            <label class="choice"><input type="radio" name="category" value="consultant" <?php echo $category === 'consultant' ? 'checked' : ''; ?>><span><strong>Consulente</strong><small>Badge personale, resta a lui</small></span></label>
        </div>
    </fieldset>
    <?php endif; ?>

    <fieldset>
        <legend>Referente interno</legend>
        <?php if ($lockHost): ?>
            <p><strong><?php echo e((string) ($preset['host_name'] ?? '')); ?></strong>
                <?php if (!empty($preset['host_email'])): ?><br><?php echo e((string) $preset['host_email']); ?><?php endif; ?>
                <?php if (!empty($preset['host_phone'])): ?><br><?php echo e((string) $preset['host_phone']); ?><?php endif; ?>
            </p>
            <p class="hint">Referente impostato sul badge consulente. Non si cambia al totem.</p>
            <input type="hidden" name="host_name" value="<?php echo e((string) ($preset['host_name'] ?? '')); ?>">
            <input type="hidden" name="host_email" value="<?php echo e((string) ($preset['host_email'] ?? '')); ?>">
            <input type="hidden" name="host_phone" value="<?php echo e((string) ($preset['host_phone'] ?? '')); ?>">
            <input type="hidden" name="host_user_id" value="<?php echo e((string) ($preset['host_user_id'] ?? '')); ?>">
            <input type="hidden" name="host_formazione_id" value="<?php echo e((string) ($preset['host_formazione_id'] ?? '')); ?>">
        <?php else: ?>
            <div class="referent"<?php echo $maskHost ? ' data-mask-host="1"' : ''; ?>>
                <div class="referent-search">
                    <label>Chi lo riceve<?php echo hqFieldHelp('Referente interno che riceve l’ospite. Digita il nome: compaiono le persone simili.'); ?>
                        <input name="host_name" required maxlength="160" autocomplete="off" data-referent-search data-gate="<?php echo e($gateToken); ?>" data-url="<?php echo e(accAppUrl('api/referents.php')); ?>" value="<?php echo e((string) ($preset['host_name'] ?? '')); ?>">
                    </label>
                    <div class="suggests" data-referent-list hidden></div>
                </div>
                <input type="hidden" name="host_user_id" value="<?php echo e((string) ($preset['host_user_id'] ?? '')); ?>">
                <input type="hidden" name="host_formazione_id" value="<?php echo e((string) ($preset['host_formazione_id'] ?? '')); ?>">
                <div class="grid-2">
                    <label>Email referente<?php echo hqFieldHelp($maskHost ? 'Email del referente, mostrata oscurata se scelta dall’elenco.' : 'Email del referente (per notifiche di ingresso).'); ?>
                        <?php if ($maskHost): ?>
                            <input type="hidden" name="host_email" value="<?php echo e($hostEmail); ?>">
                            <input type="text" maxlength="190" data-host-email-show autocomplete="off" value="<?php echo e($hostContactsLocked ? hqMaskEmail($hostEmail) : $hostEmail); ?>" <?php echo $hostContactsLocked ? 'readonly' : ''; ?>>
                        <?php else: ?>
                            <input name="host_email" type="email" maxlength="190" value="<?php echo e($hostEmail); ?>">
                        <?php endif; ?>
                    </label>
                    <label>Telefono referente<?php echo hqFieldHelp($maskHost ? 'Telefono del referente, mostrato oscurato se scelto dall’elenco.' : 'Telefono del referente interno.'); ?>
                        <?php if ($maskHost): ?>
                            <input type="hidden" name="host_phone" value="<?php echo e($hostPhone); ?>">
                            <input type="text" maxlength="60" data-host-phone-show autocomplete="off" value="<?php echo e($hostContactsLocked ? hqMaskPhone($hostPhone) : $hostPhone); ?>" <?php echo $hostContactsLocked ? 'readonly' : ''; ?>>
                        <?php else: ?>
                            <input name="host_phone" type="tel" maxlength="60" value="<?php echo e($hostPhone); ?>">
                        <?php endif; ?>
                    </label>
                </div>
                <p class="hint" id="shift-note" data-shift-url="<?php echo e(accAppUrl('api/shift.php')); ?>"></p>
            </div>
        <?php endif; ?>
    </fieldset>

    <fieldset>
        <legend>Dove si trova</legend>
        <div class="choices"<?php echo count($areaChoices) < 2 ? ' hidden' : ''; ?>>
            <?php if ($showOffice): ?>
            <label class="choice"><input type="radio" name="area" value="office" <?php echo $area === 'office' ? 'checked' : ''; ?>><span><strong>Uffici o sala</strong><small>Ufficio preciso o sala riunioni</small></span></label>
            <?php endif; ?>
            <?php if ($hasWarehouse): ?>
            <label class="choice"><input type="radio" name="area" value="warehouse" <?php echo $area === 'warehouse' ? 'checked' : ''; ?>><span><strong>Magazzino</strong><small>Serve la zona</small></span></label>
            <?php endif; ?>
            <?php if ($hasCantiere): ?>
            <label class="choice"><input type="radio" name="area" value="cantiere" <?php echo $area === 'cantiere' ? 'checked' : ''; ?>><span><strong>Cantiere</strong><small>Serve la zona di cantiere</small></span></label>
            <?php endif; ?>
        </div>
        <?php if ($showOffice): ?>
        <div class="when-office">
            <?php if ($hasOfficePlaces): ?>
                <label>Sala o ufficio<?php echo hqFieldHelp('Dove si troverà l’ospite (ufficio o sala riunioni).'); ?>
                    <select name="place_ref">
                        <option value="">Scegli</option>
                        <?php if ($offices): ?>
                            <optgroup label="Uffici">
                                <?php foreach ($offices as $office): ?>
                                    <?php $val = 'o:' . (int) $office['id']; ?>
                                    <option value="<?php echo e($val); ?>" <?php echo $placeRef === $val ? 'selected' : ''; ?>><?php echo e((string) $office['name']); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if ($rooms): ?>
                            <optgroup label="Sale riunioni">
                                <?php foreach ($rooms as $room): ?>
                                    <?php $val = 'r:' . (string) $room['name']; ?>
                                    <option value="<?php echo e($val); ?>" <?php echo $placeRef === $val ? 'selected' : ''; ?>><?php echo e((string) $room['name']); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </label>
            <?php else: ?>
                <label>Sala o ufficio<?php echo hqFieldHelp('Indica liberamente dove si troverà l’ospite (nessun ufficio ancora in elenco).'); ?>
                    <input name="place_office" maxlength="191" required value="<?php echo e((string) ($preset['place_label'] ?? '')); ?>">
                </label>
                <p class="hint">Nessuna zona ufficio configurata. Un amministratore le aggiunge in Zone (tipo Ufficio).</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($hasWarehouse): ?>
        <div class="when-warehouse">
            <label>Zona di magazzino<?php echo hqFieldHelp('Zona del magazzino in cui si trova l’ospite.'); ?>
                <select name="zone_id">
                    <option value="">Scegli</option>
                    <?php foreach ($zones as $zone): ?>
                        <option value="<?php echo (int) $zone['id']; ?>" <?php echo $area === 'warehouse' && (int) ($preset['zone_id'] ?? 0) === (int) $zone['id'] ? 'selected' : ''; ?>><?php echo e((string) $zone['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php endif; ?>
        <?php if ($hasCantiere): ?>
        <div class="when-cantiere">
            <label>Zona di cantiere<?php echo hqFieldHelp('Area del cantiere in cui si trova l’ospite (es. lotto, basamento, prefabbricati).'); ?>
                <select name="cantiere_zone_id">
                    <option value="">Scegli</option>
                    <?php foreach ($cantiereZones as $zone): ?>
                        <option value="<?php echo (int) $zone['id']; ?>" <?php echo $area === 'cantiere' && (int) ($preset['zone_id'] ?? 0) === (int) $zone['id'] ? 'selected' : ''; ?>><?php echo e((string) $zone['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php endif; ?>
    </fieldset>

    <?php if (!$lockHost): ?>
    <label>Uscita prevista<?php echo hqFieldHelp('Orario previsto di uscita (facoltativo, utile per la reception).'); ?>
        <input name="expected_until" type="time">
    </label>
    <?php endif; ?>

    <?php if (empty($preset['relocate'])): ?>
        <?php
        global $pdo;
        if ($pdo instanceof PDO) {
            $checked = !empty($preset['privacy_ack']) && (string) $preset['privacy_ack'] === '1';
            accRenderPrivacyAck($pdo, $checked);
        }
        ?>
    <?php endif; ?>

    <button class="btn btn-primary" type="submit"><?php echo e($submit); ?></button>
</form>
<?php if (!$lockHost): ?>
<script src="<?php echo e(accAppUrl('js/referent.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/referent.js')); ?>"></script>
<?php endif; ?>
    <?php
}
