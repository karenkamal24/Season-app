<?php

namespace App\Filament\Resources\Groups\Tables;

use App\Helpers\LanguageHelper;
use App\Models\Group;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class GroupsTable
{
    public static function configure(Table $table): Table
    {
        $isArabic = LanguageHelper::isArabic();

        return $table
            ->columns([
                TextColumn::make('name')
                    ->label($isArabic ? 'اسم المجموعة' : 'Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('owner.name')
                    ->label($isArabic ? 'المالك' : 'Owner')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('members_count')
                    ->label($isArabic ? 'عدد الأعضاء' : 'Members')
                    ->counts('members')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('status')
                    ->label($isArabic ? 'الحالة' : 'Status')
                    ->badge()
                    ->state(fn (Group $record): string => $record->status())
                    ->formatStateUsing(function (string $state, Group $record) use ($isArabic): string {
                        return match ($state) {
                            'scheduled' => $isArabic
                                ? 'قريبًا – ' . ($record->activates_at?->format('Y-m-d H:i') ?? '')
                                : 'Coming Soon – ' . ($record->activates_at?->format('Y-m-d H:i') ?? ''),
                            'active' => $isArabic ? 'نشطة' : 'Active',
                            default => $isArabic ? 'غير نشطة' : 'Inactive',
                        };
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'scheduled' => 'warning',
                        'active' => 'success',
                        default => 'gray',
                    }),

                ToggleColumn::make('is_active')
                    ->label($isArabic ? 'تفعيل' : 'Active')
                    ->updateStateUsing(function (Group $record, bool $state): bool {
                        $record->is_active = $state;

                        if ($state) {
                            $record->activates_at = null;
                        }

                        $record->save();

                        return (bool) $record->is_active;
                    })
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label($isArabic ? 'تاريخ الإنشاء' : 'Created At')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label($isArabic ? 'الحالة' : 'Status')
                    ->options([
                        'active' => $isArabic ? 'نشطة' : 'Active',
                        'scheduled' => $isArabic ? 'قريبًا (مجدولة)' : 'Scheduled',
                        'inactive' => $isArabic ? 'غير نشطة' : 'Inactive',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if ($value === null || $value === '') {
                            return $query;
                        }

                        $now = now();

                        return match ($value) {
                            'scheduled' => $query
                                ->whereNotNull('activates_at')
                                ->where('activates_at', '>', $now),
                            'active' => $query
                                ->where('is_active', true)
                                ->where(fn (Builder $q) => $q
                                    ->whereNull('activates_at')
                                    ->orWhere('activates_at', '<=', $now)),
                            'inactive' => $query
                                ->where('is_active', false)
                                ->where(fn (Builder $q) => $q
                                    ->whereNull('activates_at')
                                    ->orWhere('activates_at', '<=', $now)),
                            default => $query,
                        };
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make()
                    ->color('primary')
                    ->icon('heroicon-o-pencil-square'),

                DeleteAction::make()
                    ->icon('heroicon-o-trash')
                    ->requiresConfirmation()
                    ->modalHeading($isArabic ? 'حذف المجموعة نهائياً' : 'Permanently Delete Group')
                    ->modalDescription($isArabic
                        ? 'تحذير: حذف المجموعة إجراء نهائي ولا يمكن التراجع عنه، وسيتم حذف جميع بيانات الأعضاء والمواقع والتنبيهات المرتبطة بها. يمكنك تعطيل المجموعة بدلاً من حذفها إذا كنت ترغب في إيقافها مؤقتاً.'
                        : 'Warning: Deleting this group is permanent and cannot be undone. All associated members, locations, and alerts will be removed. Consider deactivating the group instead if you only want to pause it.'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->requiresConfirmation()
                        ->modalHeading($isArabic ? 'حذف المجموعات المحددة نهائياً' : 'Permanently Delete Selected Groups')
                        ->modalDescription($isArabic
                            ? 'تحذير: حذف المجموعات إجراء نهائي ولا يمكن التراجع عنه، وسيتم حذف جميع البيانات المرتبطة بها. يمكنك تعطيل المجموعات بدلاً من حذفها إذا كنت ترغب في إيقافها مؤقتاً.'
                            : 'Warning: Deleting these groups is permanent and cannot be undone. All associated data will be removed. Consider deactivating the groups instead if you only want to pause them.'),
                ]),
            ]);
    }
}
