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
    string $submit = '',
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
    if ($submit === '') {
        $submit = function_exists('__') ? __('kiosk.register_entry') : 'Registra ingresso';
    }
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
        <label><?php echo e(__('form.full_name')); ?><?php echo hqFieldHelp(__('form.full_name_help')); ?>
            <input name="visitor_name" required maxlength="160" autocomplete="name" value="<?php echo e((string) ($preset['visitor_name'] ?? '')); ?>" <?php echo $lockName ? 'readonly' : ''; ?>>
        </label>
        <label><?php echo e(__('form.company')); ?><?php echo hqFieldHelp(__('form.company_help')); ?>
            <input name="company" maxlength="160" autocomplete="organization" value="<?php echo e((string) ($preset['company'] ?? '')); ?>" <?php echo $lockName ? 'readonly' : ''; ?>>
        </label>
        <?php if (!$lockName): ?>
            <label><?php echo e(__('form.email')); ?><?php echo hqFieldHelp(__('form.email_help')); ?>
                <input name="visitor_email" type="email" maxlength="190" autocomplete="email" value="<?php echo e((string) ($preset['visitor_email'] ?? '')); ?>">
            </label>
            <label><?php echo e(__('form.phone')); ?><?php echo hqFieldHelp(__('form.phone_help')); ?>
                <input name="visitor_phone" type="tel" maxlength="60" autocomplete="tel" value="<?php echo e((string) ($preset['visitor_phone'] ?? '')); ?>">
            </label>
        <?php else: ?>
            <input type="hidden" name="visitor_email" value="<?php echo e((string) ($preset['visitor_email'] ?? '')); ?>">
            <input type="hidden" name="visitor_phone" value="<?php echo e((string) ($preset['visitor_phone'] ?? '')); ?>">
        <?php endif; ?>
    </div>

    <?php if (!$hideCategory): ?>
    <fieldset>
        <legend><?php echo e(__('form.badge_type')); ?></legend>
        <div class="choices">
            <label class="choice"><input type="radio" name="category" value="visitor" <?php echo $category === 'visitor' ? 'checked' : ''; ?>><span><strong><?php echo e(__('form.visitor')); ?></strong><small><?php echo e(__('form.visitor_hint')); ?></small></span></label>
            <label class="choice"><input type="radio" name="category" value="consultant" <?php echo $category === 'consultant' ? 'checked' : ''; ?>><span><strong><?php echo e(__('form.consultant')); ?></strong><small><?php echo e(__('form.consultant_hint')); ?></small></span></label>
        </div>
    </fieldset>
    <?php endif; ?>

    <fieldset>
        <legend><?php echo e(__('form.host')); ?></legend>
        <?php if ($lockHost): ?>
            <p><strong><?php echo e((string) ($preset['host_name'] ?? '')); ?></strong>
                <?php if (!empty($preset['host_email'])): ?><br><?php echo e((string) $preset['host_email']); ?><?php endif; ?>
                <?php if (!empty($preset['host_phone'])): ?><br><?php echo e((string) $preset['host_phone']); ?><?php endif; ?>
            </p>
            <p class="hint"><?php echo e(__('form.host_locked')); ?></p>
            <input type="hidden" name="host_name" value="<?php echo e((string) ($preset['host_name'] ?? '')); ?>">
            <input type="hidden" name="host_email" value="<?php echo e((string) ($preset['host_email'] ?? '')); ?>">
            <input type="hidden" name="host_phone" value="<?php echo e((string) ($preset['host_phone'] ?? '')); ?>">
            <input type="hidden" name="host_user_id" value="<?php echo e((string) ($preset['host_user_id'] ?? '')); ?>">
            <input type="hidden" name="host_formazione_id" value="<?php echo e((string) ($preset['host_formazione_id'] ?? '')); ?>">
        <?php else: ?>
            <div class="referent"<?php echo $maskHost ? ' data-mask-host="1"' : ''; ?>>
                <div class="referent-search">
                    <label><?php echo e(__('form.host_who')); ?><?php echo hqFieldHelp(__('form.host_who_help')); ?>
                        <input name="host_name" required maxlength="160" autocomplete="off" data-referent-search data-gate="<?php echo e($gateToken); ?>" data-url="<?php echo e(accAppUrl('api/referents.php')); ?>" value="<?php echo e((string) ($preset['host_name'] ?? '')); ?>">
                    </label>
                    <div class="suggests" data-referent-list hidden></div>
                </div>
                <input type="hidden" name="host_user_id" value="<?php echo e((string) ($preset['host_user_id'] ?? '')); ?>">
                <input type="hidden" name="host_formazione_id" value="<?php echo e((string) ($preset['host_formazione_id'] ?? '')); ?>">
                <div class="grid-2">
                    <label><?php echo e(__('form.host_email')); ?><?php echo hqFieldHelp($maskHost ? __('form.host_email_mask') : __('form.host_email_help')); ?>
                        <?php if ($maskHost): ?>
                            <input type="hidden" name="host_email" value="<?php echo e($hostEmail); ?>">
                            <input type="text" maxlength="190" data-host-email-show autocomplete="off" value="<?php echo e($hostContactsLocked ? hqMaskEmail($hostEmail) : $hostEmail); ?>" <?php echo $hostContactsLocked ? 'readonly' : ''; ?>>
                        <?php else: ?>
                            <input name="host_email" type="email" maxlength="190" value="<?php echo e($hostEmail); ?>">
                        <?php endif; ?>
                    </label>
                    <label><?php echo e(__('form.host_phone')); ?><?php echo hqFieldHelp($maskHost ? __('form.host_phone_mask') : __('form.host_phone_help')); ?>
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
        <legend><?php echo e(__('form.where')); ?></legend>
        <div class="choices"<?php echo count($areaChoices) < 2 ? ' hidden' : ''; ?>>
            <?php if ($showOffice): ?>
            <label class="choice"><input type="radio" name="area" value="office" <?php echo $area === 'office' ? 'checked' : ''; ?>><span><strong><?php echo e(__('form.office_or_room')); ?></strong><small><?php echo e(__('form.office_or_room_hint')); ?></small></span></label>
            <?php endif; ?>
            <?php if ($hasWarehouse): ?>
            <label class="choice"><input type="radio" name="area" value="warehouse" <?php echo $area === 'warehouse' ? 'checked' : ''; ?>><span><strong><?php echo e(__('form.warehouse')); ?></strong><small><?php echo e(__('form.warehouse_hint')); ?></small></span></label>
            <?php endif; ?>
            <?php if ($hasCantiere): ?>
            <label class="choice"><input type="radio" name="area" value="cantiere" <?php echo $area === 'cantiere' ? 'checked' : ''; ?>><span><strong><?php echo e(__('form.cantiere')); ?></strong><small><?php echo e(__('form.cantiere_hint')); ?></small></span></label>
            <?php endif; ?>
        </div>
        <?php if ($showOffice): ?>
        <div class="when-office">
            <?php if ($hasOfficePlaces): ?>
                <label><?php echo e(__('form.room_or_office')); ?><?php echo hqFieldHelp(__('form.room_or_office_help')); ?>
                    <select name="place_ref">
                        <option value=""><?php echo e(__('common.choose')); ?></option>
                        <?php if ($offices): ?>
                            <optgroup label="<?php echo e(__('form.offices')); ?>">
                                <?php foreach ($offices as $office): ?>
                                    <?php $val = 'o:' . (int) $office['id']; ?>
                                    <option value="<?php echo e($val); ?>" <?php echo $placeRef === $val ? 'selected' : ''; ?>><?php echo e((string) $office['name']); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if ($rooms): ?>
                            <optgroup label="<?php echo e(__('form.meeting_rooms')); ?>">
                                <?php foreach ($rooms as $room): ?>
                                    <?php $val = 'r:' . (string) $room['name']; ?>
                                    <option value="<?php echo e($val); ?>" <?php echo $placeRef === $val ? 'selected' : ''; ?>><?php echo e((string) $room['name']); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </label>
            <?php else: ?>
                <label><?php echo e(__('form.room_or_office')); ?><?php echo hqFieldHelp(__('form.room_or_office_free')); ?>
                    <input name="place_office" maxlength="191" required value="<?php echo e((string) ($preset['place_label'] ?? '')); ?>">
                </label>
                <p class="hint"><?php echo e(__('form.no_office_zones')); ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($hasWarehouse): ?>
        <div class="when-warehouse">
            <label><?php echo e(__('form.warehouse_zone')); ?><?php echo hqFieldHelp(__('form.warehouse_zone_help')); ?>
                <select name="zone_id">
                    <option value=""><?php echo e(__('common.choose')); ?></option>
                    <?php foreach ($zones as $zone): ?>
                        <option value="<?php echo (int) $zone['id']; ?>" <?php echo $area === 'warehouse' && (int) ($preset['zone_id'] ?? 0) === (int) $zone['id'] ? 'selected' : ''; ?>><?php echo e((string) $zone['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php endif; ?>
        <?php if ($hasCantiere): ?>
        <div class="when-cantiere">
            <label><?php echo e(__('form.cantiere_zone')); ?><?php echo hqFieldHelp(__('form.cantiere_zone_help')); ?>
                <select name="cantiere_zone_id">
                    <option value=""><?php echo e(__('common.choose')); ?></option>
                    <?php foreach ($cantiereZones as $zone): ?>
                        <option value="<?php echo (int) $zone['id']; ?>" <?php echo $area === 'cantiere' && (int) ($preset['zone_id'] ?? 0) === (int) $zone['id'] ? 'selected' : ''; ?>><?php echo e((string) $zone['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php endif; ?>
    </fieldset>

    <?php if (!$lockHost): ?>
    <label><?php echo e(__('form.expected_out')); ?><?php echo hqFieldHelp(__('form.expected_out_help')); ?>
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
