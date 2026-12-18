<?php

namespace App\Filament\Support;

use App\Support\CrmPagination;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;

final class CrmTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->deferFilters()
            ->filtersLayout(FiltersLayout::Modal)
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->button()
                ->label('Filters')
                ->icon(Heroicon::OutlinedFunnel)
                ->color('gray'))
            ->filtersFormColumns([
                'default' => 1,
                'md' => 2,
            ])
            ->paginationPageOptions(CrmPagination::perPageOptions())
            ->defaultPaginationPageOption(CrmPagination::PER_PAGE)
            ->striped();
    }
}
