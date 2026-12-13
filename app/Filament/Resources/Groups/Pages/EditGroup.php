<?php

namespace App\Filament\Resources\Groups\Pages;

use App\Filament\Resources\Groups\GroupResource;
use App\Helpers\LanguageHelper;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGroup extends EditRecord
{
    protected static string $resource = GroupResource::class;

    protected function getHeaderActions(): array
    {
        $isArabic = LanguageHelper::isArabic();

        return [
            DeleteAction::make()
                ->requiresConfirmation()
                ->modalHeading($isArabic ? 'حذف المجموعة نهائياً' : 'Permanently Delete Group')
                ->modalDescription($isArabic
                    ? 'تحذير: حذف المجموعة إجراء نهائي ولا يمكن التراجع عنه، وسيتم حذف جميع بيانات الأعضاء والمواقع والتنبيهات المرتبطة بها. يمكنك تعطيل المجموعة بدلاً من حذفها إذا كنت ترغب في إيقافها مؤقتاً.'
                    : 'Warning: Deleting this group is permanent and cannot be undone. All associated members, locations, and alerts will be removed. Consider deactivating the group instead if you only want to pause it.'),
        ];
    }
}
