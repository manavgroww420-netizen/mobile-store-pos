<?php
declare(strict_types=1);

namespace AMH\Controllers;

use AMH\Auth;
use AMH\AuditLogger;
use AMH\Security;
use AMH\Settings;
use AMH\View;

/**
 * Dynamic Store Settings Controller (Owner Only)
 */
class SettingsController
{
    public function index(): void
    {
        Auth::requireLogin();
        if (!Auth::isOwner()) {
            View::flash('danger', 'Only the Store Owner can modify system settings.');
            Security::safeRedirect('/');
            return;
        }

        $settings = Settings::all();
        $warrantyParts = Settings::getList('warranty_parts', []);
        $warrantyDurations = Settings::getList('warranty_durations', []);
        $variationAttrs = Settings::getList('catalog_variation_attributes', []);

        View::render('settings/index', [
            'pageTitle'         => 'Store Settings & Customization',
            'settings'          => $settings,
            'warrantyPartsText' => implode("\n", $warrantyParts),
            'warrantyDurations' => $warrantyDurations,
            'variationAttrsText'=> implode("\n", $variationAttrs),
        ]);
    }

    public function update(): void
    {
        Auth::requireLogin();
        if (!Auth::isOwner()) {
            View::flash('danger', 'Unauthorized: Owner access required.');
            Security::safeRedirect('/');
            return;
        }

        Security::requireCsrfToken();

        $old = Settings::all();

        // 1. Parse Warranty Parts (one per line)
        $partsRaw = trim((string)($_POST['warranty_parts_text'] ?? ''));
        $partsList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $partsRaw) ?: [])));
        if (empty($partsList)) {
            $partsList = ['Battery', 'Motherboard', 'Display'];
        }

        // 2. Parse Warranty Durations (rows of label + days)
        $durLabels = $_POST['dur_label'] ?? [];
        $durDays   = $_POST['dur_days'] ?? [];
        $durations = [];
        if (is_array($durLabels) && is_array($durDays)) {
            foreach ($durLabels as $idx => $lbl) {
                $cleanLbl = trim((string)$lbl);
                $days = max(0, (int)($durDays[$idx] ?? 0));
                if ($cleanLbl !== '') {
                    $durations[] = ['label' => $cleanLbl, 'days' => $days];
                }
            }
        }
        if (empty($durations)) {
            $durations = [
                ['label' => 'No Warranty', 'days' => 0],
                ['label' => '3 Months', 'days' => 90],
                ['label' => '6 Months', 'days' => 180],
                ['label' => '1 Year', 'days' => 365],
            ];
        }

        // 3. Parse Catalog Variation Attributes (one per line)
        $attrsRaw = trim((string)($_POST['variation_attrs_text'] ?? ''));
        $attrsList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $attrsRaw) ?: [])));
        if (empty($attrsList)) {
            $attrsList = ['RAM', 'Storage', 'Color'];
        }

        $ownerTimeout = max(0, min(1440, (int)($_POST['owner_idle_timeout_minutes'] ?? 15)));
        $staffTimeout = max(0, min(1440, (int)($_POST['staff_idle_timeout_minutes'] ?? 0)));

        $updates = [
            'shop_name'                    => trim((string)($_POST['shop_name'] ?? 'Mobile Hub POS')) ?: 'Mobile Hub POS',
            'shop_tagline'                 => trim((string)($_POST['shop_tagline'] ?? '')),
            'shop_address'                 => trim((string)($_POST['shop_address'] ?? '')),
            'shop_phone'                   => trim((string)($_POST['shop_phone'] ?? '')),
            'shop_email'                   => trim((string)($_POST['shop_email'] ?? '')),
            'shop_currency_symbol'         => trim((string)($_POST['shop_currency_symbol'] ?? '₹')) ?: '₹',
            'owner_idle_timeout_minutes'   => (string)$ownerTimeout,
            'staff_idle_timeout_minutes'   => (string)$staffTimeout,
            'warranty_parts'               => json_encode($partsList, JSON_UNESCAPED_UNICODE),
            'warranty_durations'           => json_encode($durations, JSON_UNESCAPED_UNICODE),
            'catalog_variation_attributes' => json_encode($attrsList, JSON_UNESCAPED_UNICODE),
            'scanner_autofocus'            => isset($_POST['scanner_autofocus']) ? '1' : '0',
            'kyc_required_for_vendors'   => isset($_POST['kyc_required_for_vendors']) ? '1' : '0',
            'bill_sales_title'           => trim((string)($_POST['bill_sales_title'] ?? 'RETAIL SALE ESTIMATE / CASH SLIP')),
            'bill_sales_toc'               => trim((string)($_POST['bill_sales_toc'] ?? '')),
            'bill_repair_title'            => trim((string)($_POST['bill_repair_title'] ?? 'SERVICE & REPAIR RECEIPT')),
            'bill_repair_toc'              => trim((string)($_POST['bill_repair_toc'] ?? '')),
            'bill_footer_text'             => trim((string)($_POST['bill_footer_text'] ?? 'THANK YOU FOR YOUR VISIT!')),
        ];

        try {
            Settings::setMany($updates);
            AuditLogger::log('SETTINGS_UPDATED', 'store_settings', 1, ['shop_name' => $old['shop_name'] ?? ''], ['shop_name' => $updates['shop_name']], 'Store settings updated');
            View::flash('success', 'All store settings, warranty options, timeouts, and bill TOC have been saved!');
        } catch (\Throwable $e) {
            View::flash('danger', 'Failed to save settings: ' . $e->getMessage());
        }

        Security::safeRedirect('/settings');
    }
}
