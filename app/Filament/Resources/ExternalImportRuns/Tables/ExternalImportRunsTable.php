<?php

namespace App\Filament\Resources\ExternalImportRuns\Tables;

use App\Support\FilamentIcon;
use App\Support\Icons\AppIcon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ExternalImportRunsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('5s')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.resources.external_import_run.fields.created_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('run_type')
                    ->label(__('admin.resources.external_import_run.fields.run_type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('admin.resources.external_import_run.run_types')[$state] ?? $state)
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('admin.resources.external_import_run.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('admin.resources.external_import_run.statuses')[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'skipped' => 'gray',
                        'failed', 'stuck' => 'danger',
                        'partial_failed' => 'warning',
                        'running' => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('team.name')
                    ->label(__('admin.resources.external_import_run.fields.team'))
                    ->placeholder('N/A')
                    ->sortable(),
                TextColumn::make('season.name')
                    ->label(__('admin.resources.external_import_run.fields.season'))
                    ->sortable(),
                TextColumn::make('imported_count')
                    ->label(__('admin.resources.external_import_run.fields.imported_count_short'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('current_item_label')
                    ->label(__('admin.resources.external_import_run.fields.current_item_label'))
                    ->wrap(),
                TextColumn::make('progress_percent')
                    ->label(__('admin.resources.external_import_run.fields.progress_percent'))
                    ->numeric(),
                TextColumn::make('updated_at')
                    ->label(__('admin.resources.external_import_run.fields.updated_at'))
                    ->dateTime()
                    ->sortable(),
                IconColumn::make('metadata.used_ai_fallback')
                    ->label(__('admin.resources.external_import_run.fields.ai'))
                    ->boolean()
                    ->trueIcon(FilamentIcon::get(AppIcon::AI))
                    ->trueColor('warning')
                    ->falseIcon('')
                    ->toggleable(),
                TextColumn::make('finished_at')
                    ->label(__('admin.resources.external_import_run.fields.duration'))
                    ->getStateUsing(fn ($record) => $record->finished_at ? $record->started_at->diffForHumans($record->finished_at, true) : '-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('run_type')
                    ->label(__('admin.resources.external_import_run.fields.run_type'))
                    ->options(fn (): array => __('admin.resources.external_import_run.run_types')),
                SelectFilter::make('status')
                    ->label(__('admin.resources.external_import_run.fields.status'))
                    ->options(fn (): array => __('admin.resources.external_import_run.statuses')),
                SelectFilter::make('team_id')
                    ->label(__('admin.resources.external_import_run.fields.team'))
                    ->relationship('team', 'name'),
                SelectFilter::make('season_id')
                    ->label(__('admin.resources.external_import_run.fields.season'))
                    ->relationship('season', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('cancel')
                    ->label(__('admin.resources.external_import_run.actions.cancel'))
                    ->icon(FilamentIcon::get(AppIcon::CANCEL))
                    ->color('danger')
                    ->authorize('view')
                    ->requiresConfirmation()
                    ->visible(fn ($record) => $record->status === 'running')
                    ->action(fn ($record) => $record->cancel()),
                Action::make('skip')
                    ->label(__('admin.resources.external_import_run.actions.skip'))
                    ->color('warning')
                    ->authorize('view')
                    ->requiresConfirmation()
                    ->visible(fn ($record) => $record->status === 'running'
                        && in_array($record->run_type, ['player_detail', 'match_detail', 'team_page'], true))
                    ->action(fn ($record) => $record->skip()),
                Action::make('markAsStuck')
                    ->label(__('admin.resources.external_import_run.actions.mark_as_stuck'))
                    ->icon(FilamentIcon::get(AppIcon::WARNING))
                    ->color('warning')
                    ->authorize('view')
                    ->requiresConfirmation()
                    ->visible(fn ($record) => $record->status === 'running')
                    ->action(fn ($record) => $record->markAsStuck()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
