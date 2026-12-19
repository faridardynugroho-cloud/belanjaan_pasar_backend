<?php

namespace App\Filament\Resources\Promo\Banners\Pages;

use App\Filament\Resources\Promo\Banners\BannerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBanners extends ManageRecords
{
    protected static string $resource = BannerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah Banner'),
        ];
    }
}