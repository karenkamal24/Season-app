<?php

namespace App\Filament\Resources\Groups\Schemas;

use App\Helpers\LanguageHelper;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class GroupForm
{
    public static function configure(Schema $schema): Schema
    {
        $isArabic = LanguageHelper::isArabic();

        return $schema
            ->columns(1)
            ->components([
                Section::make($isArabic ? 'معلومات المجموعة' : 'Group Information')
                    ->schema([
                        TextInput::make('name')
                            ->label($isArabic ? 'اسم المجموعة' : 'Name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('safety_radius')
                            ->label($isArabic ? 'نطاق الأمان (متر)' : 'Safety Radius (m)')
                            ->numeric()
                            ->required()
                            ->minValue(10)
                            ->maxValue(5000),

                        Textarea::make('description')
                            ->label($isArabic ? 'الوصف' : 'Description')
                            ->maxLength(1000)
                            ->rows(3)
                            ->columnSpanFull(),

                        Toggle::make('notifications_enabled')
                            ->label($isArabic ? 'تفعيل الإشعارات' : 'Notifications Enabled')
                            ->default(true),

                        Toggle::make('is_active')
                            ->label($isArabic ? 'نشطة' : 'Active')
                            ->default(true),

                        DateTimePicker::make('activates_at')
                            ->label($isArabic ? 'موعد التفعيل التلقائي' : 'Scheduled Activation')
                            ->helperText($isArabic
                                ? 'تُفعَّل المجموعة تلقائياً في هذا التاريخ والوقت، وتبقى غير نشطة حتى يحين الموعد.'
                                : 'The group activates automatically at this date and time and remains inactive until then.')
                            ->nullable()
                            ->native(false)
                            ->seconds(false)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
