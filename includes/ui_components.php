<?php
/**
 * Leula Events — Shared Minimalistic UI Components
 * Reusable helpers: KpiCard, ChartCard, FilterBar, EmptyState, RowMenu, EventSwitcher
 */

if (!function_exists('ui_kpi_card')) {
    /**
     * Render a vertically stacked KPI card matching the glass mockup:
     * muted label -> large number -> one muted detail line.
     */
    function ui_kpi_card(string $label, string $value, ?string $meta = null, string $id = ''): string {
        $idAttr = $id !== '' ? ' id="' . e($id) . '"' : '';
        $metaHtml = ($meta !== null && $meta !== '')
            ? '<div class="ds-kpi-meta">' . e($meta) . '</div>'
            : '';
        return '<div class="ds-kpi"' . $idAttr . '>'
            . '<div class="ds-kpi-label">' . e($label) . '</div>'
            . '<div class="ds-kpi-value">' . e($value) . '</div>'
            . $metaHtml
            . '</div>';
    }
}

if (!function_exists('ui_chart_card')) {
    /**
     * Render a minimal ChartCard container with header, optional right controls, and body slot.
     */
    function ui_chart_card(string $title, string $bodyHtml, string $subtitle = '', string $controlsHtml = '', string $extraClass = ''): string {
        $sub = $subtitle !== '' ? '<p class="ds-card-sub">' . e($subtitle) . '</p>' : '';
        $ctrl = $controlsHtml !== '' ? '<div class="ds-card-controls">' . $controlsHtml . '</div>' : '';
        return '<section class="ds-card ' . e($extraClass) . '">'
            . '<div class="ds-card-head">'
            . '<div><h2 class="ds-card-title">' . e($title) . '</h2>' . $sub . '</div>'
            . $ctrl
            . '</div>'
            . '<div class="ds-card-body">' . $bodyHtml . '</div>'
            . '</section>';
    }
}

if (!function_exists('ui_empty_state')) {
    /**
     * Minimal empty state: one line of text and one optional action, no illustrations.
     */
    function ui_empty_state(string $message, ?string $actionLabel = null, ?string $actionHref = null, ?string $actionAttr = null): string {
        $btn = '';
        if ($actionLabel !== null && $actionLabel !== '') {
            if ($actionHref !== null && $actionHref !== '') {
                $btn = '<a href="' . e($actionHref) . '" class="ds-btn ds-btn-secondary ds-btn-sm">' . e($actionLabel) . '</a>';
            } elseif ($actionAttr !== null && $actionAttr !== '') {
                $btn = '<button type="button" class="ds-btn ds-btn-secondary ds-btn-sm" ' . $actionAttr . '>' . e($actionLabel) . '</button>';
            }
        }
        return '<div class="ds-empty">'
            . '<p class="ds-empty-text">' . e($message) . '</p>'
            . $btn
            . '</div>';
    }
}

if (!function_exists('ui_event_switcher')) {
    /**
     * Styled popover Event Switcher dropdown with checkmarks (replaces native <select>).
     */
    function ui_event_switcher(array $events, int $selectedEventId, string $baseUrl, string $paramName = 'event_id'): string {
        if (empty($events)) return '';
        $currentTitle = 'Select event';
        foreach ($events as $ev) {
            if ((int)$ev['id'] === $selectedEventId) {
                $currentTitle = (string)$ev['title'];
                break;
            }
        }
        $items = '';
        foreach ($events as $ev) {
            $id = (int)$ev['id'];
            $active = ($id === $selectedEventId);
            $sep = str_contains($baseUrl, '?') ? '&' : '?';
            $href = $baseUrl . $sep . rawurlencode($paramName) . '=' . $id;
            $subParts = array_filter([
                !empty($ev['start_date']) ? date('M d, Y', strtotime($ev['start_date'])) : '',
                trim((string)($ev['venue_name'] ?? ''))
            ]);
            $sub = !empty($subParts) ? '<span class="ds-pop-sub">' . e(implode(' · ', $subParts)) . '</span>' : '';
            $check = $active
                ? '<svg class="ds-pop-check" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'
                : '<span class="ds-pop-check-spacer"></span>';
            $items .= '<a href="' . e($href) . '" class="ds-pop-item' . ($active ? ' is-active' : '') . '" role="option" aria-selected="' . ($active ? 'true' : 'false') . '">'
                . $check
                . '<span class="ds-pop-text"><span class="ds-pop-label">' . e($ev['title']) . '</span>' . $sub . '</span>'
                . '</a>';
        }
        return '<div class="ds-popover" data-ds-popover>'
            . '<button type="button" class="ds-select-btn" data-ds-popover-trigger aria-haspopup="listbox" aria-expanded="false">'
            . '<span class="ds-select-btn-text">' . e($currentTitle) . '</span>'
            . '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>'
            . '</button>'
            . '<div class="ds-popover-menu" data-ds-popover-menu role="listbox">' . $items . '</div>'
            . '</div>';
    }
}

if (!function_exists('ui_filter_bar')) {
    /**
     * Unified FilterBar component for all list pages (Guests, Passes, Attendance, Reports, WhatsApp, Events).
     *
     * @param array $config [
     *   'table' => '#guestsTable',
     *   'searchPlaceholder' => 'Search guests...',
     *   'unitSingular' => 'guest',
     *   'unitPlural' => 'guests',
     *   'totalCount' => 24,
     *   'filters' => [
     *     ['key' => 'category', 'label' => 'Category', 'options' => [['value' => 'VIP', 'label' => 'VIP'], ...]],
     *     ['key' => 'status',   'label' => 'Status',   'options' => [['value' => 'checked_in', 'label' => 'Checked in'], ...]],
     *   ],
     *   'eventSwitcherHtml' => '', // optional styled event switcher inside toolbar
     * ]
     */
    function ui_filter_bar(array $config): string {
        $table = (string)($config['table'] ?? '#dataTable');
        $placeholder = (string)($config['searchPlaceholder'] ?? 'Search...');
        $unitSingular = (string)($config['unitSingular'] ?? 'item');
        $unitPlural = (string)($config['unitPlural'] ?? 'items');
        $totalCount = (int)($config['totalCount'] ?? 0);
        $filters = is_array($config['filters'] ?? null) ? $config['filters'] : [];
        $eventSwitcherHtml = (string)($config['eventSwitcherHtml'] ?? '');

        $filterDropdowns = '';
        foreach ($filters as $f) {
            $key = (string)$f['key'];
            $label = (string)$f['label'];
            $options = is_array($f['options'] ?? null) ? $f['options'] : [];

            $optsHtml = '<button type="button" class="ds-pop-item is-active" data-ds-filter-opt="" data-ds-filter-label="All">'
                . '<svg class="ds-pop-check" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'
                . '<span class="ds-pop-text"><span class="ds-pop-label">All ' . e(strtolower($label)) . '</span></span>'
                . '</button>';
            foreach ($options as $opt) {
                $val = (string)$opt['value'];
                $optLabel = (string)$opt['label'];
                $optsHtml .= '<button type="button" class="ds-pop-item" data-ds-filter-opt="' . e($val) . '" data-ds-filter-label="' . e($optLabel) . '">'
                    . '<svg class="ds-pop-check" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'
                    . '<span class="ds-pop-text"><span class="ds-pop-label">' . e($optLabel) . '</span></span>'
                    . '</button>';
            }

            $filterDropdowns .= '<div class="ds-popover" data-ds-popover data-ds-filter="' . e($key) . '" data-ds-filter-title="' . e($label) . '">'
                . '<button type="button" class="ds-select-btn" data-ds-popover-trigger aria-haspopup="listbox" aria-expanded="false">'
                . '<span class="ds-select-btn-text" data-ds-filter-display>' . e($label) . '</span>'
                . '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>'
                . '</button>'
                . '<div class="ds-popover-menu" data-ds-popover-menu role="listbox">' . $optsHtml . '</div>'
                . '</div>';
        }

        $countLabel = $totalCount . ' ' . ($totalCount === 1 ? $unitSingular : $unitPlural);

        return '<div class="ds-filterbar" data-ds-filterbar="' . e($table) . '" data-unit-singular="' . e($unitSingular) . '" data-unit-plural="' . e($unitPlural) . '">'
            . '<div class="ds-filterbar-row">'
            . '<div class="ds-filterbar-left">'
            . '<div class="ds-search">'
            . '<svg class="ds-search-ico" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>'
            . '<input type="search" class="ds-search-input" data-ds-search placeholder="' . e($placeholder) . '" aria-label="' . e($placeholder) . '">'
            . '</div>'
            . $filterDropdowns
            . $eventSwitcherHtml
            . '<button type="button" class="ds-clear-btn" data-ds-clear style="display:none;">Clear</button>'
            . '</div>'
            . '<div class="ds-result-count" data-ds-count>' . e($countLabel) . '</div>'
            . '</div>'
            . '<div class="ds-chips" data-ds-chips style="display:none;"></div>'
            . '</div>';
    }
}

if (!function_exists('ui_menu_icon')) {
    function ui_menu_icon(string $name): string {
        $icons = [
            'edit'     => '<path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>',
            'send'     => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
            'copy'     => '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/>',
            'ban'      => '<circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>',
            'trash'    => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 011-1h4a1 1 0 011 1v2"/>',
            'eye'      => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
            'tag'      => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
            'download' => '<path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
            'users'    => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/>',
            'palette'  => '<circle cx="12" cy="12" r="9"/><circle cx="8" cy="10" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16" cy="10" r="1"/>',
            'qr'       => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v7M14 20h3"/>',
        ];
        if (!isset($icons[$name])) return '';
        return '<svg class="ds-pop-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
    }
}

if (!function_exists('ui_render_menu_items')) {
    function ui_render_menu_items(array $items): string {
        $html = '';
        $hasNormal = false;
        $dividerInserted = false;
        foreach ($items as $item) {
            if (empty($item)) continue;
            if (!empty($item['divider'])) {
                $html .= '<div class="ds-pop-divider" role="separator"></div>';
                $dividerInserted = true;
                continue;
            }
            $isDanger = !empty($item['danger']);
            if ($isDanger && $hasNormal && !$dividerInserted) {
                $html .= '<div class="ds-pop-divider" role="separator"></div>';
                $dividerInserted = true;
            }
            if (!$isDanger) $hasNormal = true;

            $cls = 'ds-pop-item' . ($isDanger ? ' is-danger' : '');
            $label = e((string)$item['label']);
            $iconName = (string)($item['icon'] ?? '');
            if ($iconName === '') {
                $low = strtolower((string)$item['label']);
                if (str_contains($low, 'edit')) $iconName = 'edit';
                elseif (str_contains($low, 'delete') || str_contains($low, 'remove')) $iconName = 'trash';
                elseif (str_contains($low, 'copy')) $iconName = 'copy';
                elseif (str_contains($low, 'resend') || str_contains($low, 'whatsapp') || str_contains($low, 'send')) $iconName = 'send';
                elseif (str_contains($low, 'revoke') || str_contains($low, 'cancel')) $iconName = 'ban';
                elseif (str_contains($low, 'open') || str_contains($low, 'view')) $iconName = 'eye';
                elseif (str_contains($low, 'guest')) $iconName = 'users';
                elseif (str_contains($low, 'card') || str_contains($low, 'design')) $iconName = 'palette';
                elseif (str_contains($low, 'scan')) $iconName = 'qr';
                elseif (str_contains($low, 'categor')) $iconName = 'tag';
                elseif (str_contains($low, 'export')) $iconName = 'download';
            }
            $iconHtml = ui_menu_icon($iconName);
            $extraAttrs = !empty($item['attrs']) ? ' ' . $item['attrs'] : '';

            if (!empty($item['href'])) {
                $target = !empty($item['target']) ? ' target="' . e($item['target']) . '" rel="noopener"' : '';
                $html .= '<a href="' . e($item['href']) . '"' . $target . $extraAttrs . ' class="' . $cls . '" role="menuitem">' . $iconHtml . '<span>' . $label . '</span></a>';
            } else {
                $onclick = !empty($item['onclick']) ? ' onclick="' . $item['onclick'] . '"' : '';
                $html .= '<button type="button" class="' . $cls . '" role="menuitem"' . $onclick . $extraAttrs . '>' . $iconHtml . '<span>' . $label . '</span></button>';
            }
        }
        return $html;
    }
}

if (!function_exists('ui_row_menu')) {
    /**
     * Body-portaled "..." overflow menu for DataTable row actions.
     */
    function ui_row_menu(array $items, string $subjectName = ''): string {
        if (empty($items)) return '';
        $ariaLabel = $subjectName !== '' ? ('Row actions for ' . $subjectName) : 'Row actions';
        $html = ui_render_menu_items($items);
        return '<div class="ds-popover ds-row-menu" data-ds-popover data-ds-portal="true">'
            . '<button type="button" class="ds-icon-btn ds-row-trigger" data-ds-popover-trigger aria-label="' . e($ariaLabel) . '" aria-haspopup="menu" aria-expanded="false">'
            . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>'
            . '</button>'
            . '<div class="ds-popover-menu ds-portal-menu" data-ds-popover-menu role="menu" aria-label="' . e($ariaLabel) . '">' . $html . '</div>'
            . '</div>';
    }
}

if (!function_exists('ui_more_menu')) {
    /**
     * Body-portaled "More" button dropdown for page header secondary actions.
     */
    function ui_more_menu(array $items, string $label = 'More'): string {
        if (empty($items)) return '';
        $html = ui_render_menu_items($items);
        return '<div class="ds-popover ds-more-menu" data-ds-popover data-ds-portal="true">'
            . '<button type="button" class="ds-btn" data-ds-popover-trigger aria-haspopup="menu" aria-expanded="false">'
            . '<span>' . e($label) . '</span>'
            . '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>'
            . '</button>'
            . '<div class="ds-popover-menu ds-portal-menu" data-ds-popover-menu role="menu" aria-label="' . e($label . ' actions') . '">' . $html . '</div>'
            . '</div>';
    }
}

if (!function_exists('ui_time_ago')) {
    function ui_time_ago(?string $datetime): string {
        if (!$datetime) return '—';
        $ts = strtotime($datetime);
        if (!$ts) return e($datetime);
        $diff = time() - $ts;
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        if ($diff < 604800) return floor($diff / 86400) . 'd ago';
        return date('M d, H:i', $ts);
    }
}

if (!function_exists('ui_csv_cell')) {
    /**
     * Sanitize a single CSV cell against spreadsheet formula injection while preserving readable values.
     */
    function ui_csv_cell($value): string {
        if ($value === null) return '';
        $str = trim((string)$value);
        if ($str === '') return '';
        // Allow international phone numbers like +255... without triggering formula mode by formatting cleanly,
        // and guard =, @, or non-phone +/- formulas.
        if (preg_match('/^[=@\t\r]/', $str) || (preg_match('/^[+\-]/', $str) && !preg_match('/^\+\d[\d\s\-()]{6,}$/', $str))) {
            return "'" . $str;
        }
        return $str;
    }
}

if (!function_exists('ui_export_csv')) {
    /**
     * Stream a clean UTF-8 (with BOM for Excel) CSV download.
     */
    function ui_export_csv(string $filename, array $headers, array $rows): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $safeName = preg_replace('/[^A-Za-z0-9._\-]/', '_', $filename);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM so Microsoft Excel opens UTF-8 characters properly
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, array_map('ui_csv_cell', $row));
        }
        fclose($out);
        exit;
    }
}
