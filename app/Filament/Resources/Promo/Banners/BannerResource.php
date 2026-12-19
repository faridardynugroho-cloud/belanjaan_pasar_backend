<?php

namespace App\Filament\Resources\Promo\Banners;

use App\Filament\Resources\Promo\Banners\Pages\ManageBanners;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class BannerResource extends Resource
{
    protected static ?string $model = Banner::class;

    protected static ?string $slug = 'promo/banner';

    protected static string|UnitEnum|null $navigationGroup = 'Promo';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Banner';

    protected static ?string $modelLabel = 'Banner';

    protected static ?string $pluralModelLabel = 'Banner';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->label('Nama banner')
                ->required()
                ->maxLength(255)
                ->helperText('Hanya untuk penanda di admin, tidak tampil di app.'),

            FileUpload::make('image')
                ->label('Gambar banner')
                ->image()
                ->required()
                ->disk('public')
                ->directory('banners')
                ->visibility('public')
                ->imageResizeMode('cover')
                ->imageCropAspectRatio('2:1')
                ->imageResizeTargetWidth('1000')
                ->imageResizeTargetHeight('500')
                ->maxSize(2048)
                ->helperText('Rasio 2:1 (disarankan 1000×500 px), maksimal 2 MB. Otomatis dipotong ke rasio ini.')
                ->columnSpanFull(),

            Grid::make(2)->schema([
                Select::make('target_type')
                    ->label('Saat banner diklik')
                    ->options([
                        Banner::TARGET_NONE => 'Tidak ke mana-mana (informasi saja)',
                        Banner::TARGET_PRODUCT => 'Buka detail produk',
                        Banner::TARGET_CATEGORY => 'Buka kategori',
                        Banner::TARGET_URL => 'Buka tautan (URL)',
                    ])
                    ->default(Banner::TARGET_NONE)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('target_value', null)),

                Select::make('target_value')
                    ->label('Produk')
                    ->options(fn () => Product::query()->orderBy('name')->pluck('name', 'product_id'))
                    ->searchable()
                    ->required()
                    ->visible(fn (Get $get) => $get('target_type') === Banner::TARGET_PRODUCT),

                Select::make('target_value')
                    ->label('Kategori')
                    ->options(fn () => Category::query()->active()->orderBy('name')->pluck('name', 'category_id'))
                    ->searchable()
                    ->required()
                    ->visible(fn (Get $get) => $get('target_type') === Banner::TARGET_CATEGORY),

                TextInput::make('target_value')
                    ->label('Tautan (URL)')
                    ->url()
                    ->regex('/^https:\/\//i')
                    ->validationMessages(['regex' => 'Tautan harus diawali https://'])
                    ->placeholder('https://')
                    ->maxLength(500)
                    ->required()
                    ->visible(fn (Get $get) => $get('target_type') === Banner::TARGET_URL),
            ]),

            Grid::make(2)->schema([
                DateTimePicker::make('start_at')
                    ->label('Mulai tayang')
                    ->seconds(false)
                    ->helperText('Kosongkan = langsung tayang.'),

                DateTimePicker::make('end_at')
                    ->label('Akhir tayang')
                    ->seconds(false)
                    ->after('start_at')
                    ->helperText('Kosongkan = tayang tanpa batas.'),
            ]),

            Grid::make(2)->schema([
                TextInput::make('sort_order')
                    ->label('Urutan tampil')
                    ->numeric()
                    ->integer()
                    ->default(0)
                    ->helperText('Angka kecil tampil lebih dulu. Bisa juga diatur dengan drag di tabel.'),

                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                ImageColumn::make('image')
                    ->label('Banner')
                    ->disk('public')
                    ->imageHeight(48)
                    ->imageWidth(96),
                TextColumn::make('title')->label('Nama')->searchable(),
                TextColumn::make('target_type')
                    ->label('Tujuan')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        Banner::TARGET_PRODUCT => 'Produk',
                        Banner::TARGET_CATEGORY => 'Kategori',
                        Banner::TARGET_URL => 'URL',
                        default => 'Informasi',
                    }),
                TextColumn::make('start_at')->label('Mulai')->dateTime('d M Y H:i')->placeholder('-')->sortable(),
                TextColumn::make('end_at')->label('Akhir')->dateTime('d M Y H:i')->placeholder('-')->sortable(),
                TextColumn::make('status_tayang')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Banner $record) => $record->statusTayang())
                    ->color(fn (string $state) => match ($state) {
                        'Tayang' => 'success',
                        'Terjadwal' => 'info',
                        'Berakhir' => 'gray',
                        default => 'warning',
                    }),
                ToggleColumn::make('is_active')->label('Aktif'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status aktif')
                    ->placeholder('Semua')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBanners::route('/'),
        ];
    }
}