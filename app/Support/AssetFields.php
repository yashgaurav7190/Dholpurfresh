<?php

namespace App\Support;

/**
 * The 19 asset types tracked for issued, used and per-VLC assets.
 *
 * API payloads keep the camelCase names the React app (and the old Node API)
 * use; the database uses snake_case columns.
 */
final class AssetFields
{
    /** camelCase API key => snake_case column */
    public const MAP = [
        'ekoDps' => 'eko_dps',
        'bondKanha' => 'bond_kanha',
        'ekoBond' => 'eko_bond',
        'ewsPlatform' => 'ews_platform',
        'ewsDisplay' => 'ews_display',
        'battery' => 'battery',
        'solarPanel' => 'solar_panel',
        'controller' => 'controller',
        'aluCan' => 'alu_can',
        'aluLid' => 'alu_lid',
        'ssCan' => 'ss_can',
        'ssLid' => 'ss_lid',
        'pvcCan' => 'pvc_can',
        'pvcLid' => 'pvc_lid',
        'charger12V' => 'charger_12v',
        'keyboard' => 'keyboard',
        'ssPlunger' => 'ss_plunger',
        'stirrer' => 'stirrer',
        'thermalPrinter' => 'thermal_printer',
    ];

    public const LABELS = [
        'ekoDps' => 'Eko DPS',
        'bondKanha' => 'Bond Kanha',
        'ekoBond' => 'Eko Bond',
        'ewsPlatform' => 'EWS Platform',
        'ewsDisplay' => 'EWS Display',
        'battery' => 'Battery',
        'solarPanel' => 'Solar Panel',
        'controller' => 'Controller',
        'aluCan' => 'Alu Can',
        'aluLid' => 'Alu Lid',
        'ssCan' => 'SS Can',
        'ssLid' => 'SS Lid',
        'pvcCan' => 'PVC Can',
        'pvcLid' => 'PVC Lid',
        'charger12V' => 'Charger 12V',
        'keyboard' => 'Keyboard',
        'ssPlunger' => 'SS Plunger',
        'stirrer' => 'Stirrer',
        'thermalPrinter' => 'Thermal Printer',
    ];

    /** Extra Excel header spellings seen in the field, per asset key. */
    public const EXCEL_HEADERS = [
        'ekoDps' => ['EKO DPS', 'DPS'],
        'bondKanha' => ['BOND KANHA', 'BOND KANHA '],
        'ekoBond' => ['EKO BOND', 'BOND'],
        'ewsPlatform' => ['EWS PLATFORM', 'EWS'],
        'ewsDisplay' => ['EWS DISPLAY', 'DISPLAY'],
        'battery' => ['BATTERY'],
        'solarPanel' => ['SOLAR PANEL', 'SOLAR'],
        'controller' => ['CONTROLAR', ' CONTROLAR', 'CONTROLLAR', 'CONTROLLER'],
        'aluCan' => ['ALU CAN', 'ALU CAN.'],
        'aluLid' => ['ALU LID', 'ALU LID.'],
        'ssCan' => ['SS CAN', 'SS CAN.'],
        'ssLid' => ['SS LID', 'SS LID.'],
        'pvcCan' => ['PVC CAN', 'PVC CAN.'],
        'pvcLid' => ['PVC LID', 'PVC LID.'],
        'charger12V' => ['CHARGER -12 V.', 'CHARGER 12V', 'CHARGER'],
        'keyboard' => ['KEYBOARD'],
        'ssPlunger' => ['SS PLUNGER', 'PLUNGER'],
        'stirrer' => ['STIRRER', 'STRIPPER'],
        'thermalPrinter' => ['THERMAL PRINTER', 'PRINTER'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::MAP);
    }

    /** @return list<string> */
    public static function columns(): array
    {
        return array_values(self::MAP);
    }

    /**
     * Read a model's quantities as an API-keyed array.
     *
     * @return array<string, int|null>
     */
    public static function fromModel(object $model, bool $nullable = false): array
    {
        $out = [];
        foreach (self::MAP as $key => $column) {
            $value = $model->{$column};
            $out[$key] = $value === null ? ($nullable ? null : 0) : (int) $value;
        }

        return $out;
    }

    /**
     * Convert API-keyed quantities to column => value pairs.
     *
     * @param  array<string, int|null>  $quantities
     * @return array<string, int|null>
     */
    public static function toColumns(array $quantities): array
    {
        $out = [];
        foreach (self::MAP as $key => $column) {
            if (array_key_exists($key, $quantities)) {
                $out[$column] = $quantities[$key];
            }
        }

        return $out;
    }
}
