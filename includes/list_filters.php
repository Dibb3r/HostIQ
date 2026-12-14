<?php

declare(strict_types=1);

/**
 * Widget filtri lista (stile Repair Tracker hubRenderLiveFilterForm).
 * GET live: testo con debounce, select al change.
 *
 * Field:
 * - name, label, value
 * - options?: [value => label] → select (+ empty?: string)
 * - placeholder?: string (input testo)
 * - hidden?: bool
 *
 * @param list<array<string,mixed>> $fields
 */
function hqRenderLiveFilterForm(string $formId, string $resetHref, array $fields): void
{
    $formId = preg_replace('/[^a-zA-Z0-9_-]/', '', $formId) ?? '';
    if ($formId === '') {
        return;
    }
    $active = false;
    foreach ($fields as $field) {
        if (!empty($field['hidden'])) {
            continue;
        }
        if (trim((string) ($field['value'] ?? '')) !== '') {
            $active = true;
            break;
        }
    }
    $resetUrl = function_exists('accAppUrl') ? accAppUrl($resetHref) : $resetHref;
    ?>
    <section class="hq-filters" aria-label="Filtri elenco">
        <form method="get" id="<?php echo e($formId); ?>" class="hq-filters-form" action="">
            <?php foreach ($fields as $field): ?>
                <?php
                $name = (string) ($field['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                if (!empty($field['hidden'])):
                    ?>
                    <input type="hidden" name="<?php echo e($name); ?>" value="<?php echo e((string) ($field['value'] ?? '')); ?>">
                <?php elseif (isset($field['options'])): ?>
                    <label class="hq-filters-field"><?php echo e((string) ($field['label'] ?? '')); ?>
                        <select name="<?php echo e($name); ?>">
                            <option value=""><?php echo e((string) ($field['empty'] ?? 'Tutti')); ?></option>
                            <?php foreach ((array) $field['options'] as $optVal => $optLabel): ?>
                                <option value="<?php echo e((string) $optVal); ?>" <?php echo (string) ($field['value'] ?? '') === (string) $optVal ? 'selected' : ''; ?>>
                                    <?php echo e((string) $optLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php else: ?>
                    <label class="hq-filters-field"><?php echo e((string) ($field['label'] ?? 'Cerca')); ?>
                        <input type="search" name="<?php echo e($name); ?>"
                               value="<?php echo e((string) ($field['value'] ?? '')); ?>"
                               placeholder="<?php echo e((string) ($field['placeholder'] ?? '')); ?>"
                               autocomplete="off">
                    </label>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($active): ?>
                <div class="hq-filters-actions">
                    <a class="btn" href="<?php echo e($resetUrl); ?>">Azzera</a>
                </div>
            <?php endif; ?>
        </form>
    </section>
    <?php
    hqRenderLiveListFilters($formId);
}

function hqRenderLiveListFilters(string $formId): void
{
    $formId = preg_replace('/[^a-zA-Z0-9_-]/', '', $formId) ?? '';
    if ($formId === '') {
        return;
    }
    $idJson = json_encode($formId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
    $focusJson = json_encode($formId . 'Focus', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
    echo '<script>(function(){var form=document.getElementById(' . $idJson . ');if(!form)return;var focusKey=' . $focusJson . ';var active=null;try{active=sessionStorage.getItem(focusKey);}catch(e){}if(active){var el=form.querySelector("[name=\\""+active+"\\"]");if(el&&(el.tagName==="INPUT")){el.focus();var len=el.value.length;if(el.setSelectionRange)el.setSelectionRange(len,len);}try{sessionStorage.removeItem(focusKey);}catch(e){}}var timer=null;function queue(input){clearTimeout(timer);timer=setTimeout(function(){try{sessionStorage.setItem(focusKey,input.name);}catch(e){}form.submit();},220);}form.querySelectorAll("input[type=text],input[type=search]").forEach(function(input){input.addEventListener("input",function(){queue(input);});input.addEventListener("keydown",function(e){if(e.key==="Enter"){e.preventDefault();clearTimeout(timer);try{sessionStorage.setItem(focusKey,input.name);}catch(err){}form.submit();}});});form.querySelectorAll("select").forEach(function(sel){sel.addEventListener("change",function(){form.submit();});});})();</script>';
}

/**
 * Query string da subset di $_GET (per redirect / action form).
 *
 * @param list<string> $keys
 */
function hqListFilterQuery(array $keys, ?array $source = null): string
{
    $source = $source ?? $_GET;
    $out = [];
    foreach ($keys as $key) {
        if (!array_key_exists($key, $source)) {
            continue;
        }
        $val = trim((string) $source[$key]);
        if ($val === '' || $val === '0') {
            // company_id=0 = platform: consentito solo se esplicitamente "platform" sentinel
            if ($key === 'company_id' && (string) $source[$key] === '0') {
                $out[$key] = '0';
            }
            continue;
        }
        $out[$key] = $val;
    }
    return $out ? http_build_query($out) : '';
}
