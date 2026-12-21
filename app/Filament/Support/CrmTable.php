<?php

namespace App\Filament\Support;

use App\Support\CrmPagination;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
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
            ->filtersFormWidth(Width::Large)
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->button()
                ->label('Filters')
                ->icon(Heroicon::OutlinedFunnel)
                ->color('gray')
                ->slideOver()
                ->stickyModalHeader()
                ->stickyModalFooter())
            ->filtersApplyAction(fn (Action $action): Action => $action
                ->label('Apply filters'))
            ->filtersFormColumns([
                'default' => 1,
                'sm' => 2,
            ])
            ->paginationPageOptions(CrmPagination::perPageOptions())
            ->defaultPaginationPageOption(CrmPagination::PER_PAGE)
            ->striped();
    }
}
