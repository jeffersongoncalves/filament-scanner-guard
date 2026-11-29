<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Concerns;

use Filament\Forms\Components\Checkbox;

/**
 * Filament 3 builds the "toggle columns" checkboxes with each column's label,
 * already translated: they must not be translated again when an app turns
 * translateLabel() on globally (a one-word label matching a lang group file
 * would come back an array, and the page answer 500).
 */
trait TogglesColumnsTranslatedOnce
{
    /**
     * @return array<Checkbox>
     */
    protected function getTableColumnToggleFormSchema(): array
    {
        return array_map(fn (Checkbox $checkbox): Checkbox => $checkbox->translateLabel(false), parent::getTableColumnToggleFormSchema());
    }
}
