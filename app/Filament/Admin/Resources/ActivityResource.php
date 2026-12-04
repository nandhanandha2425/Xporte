<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ActivityResource\Pages\ListActivities;
use App\Models\Activity;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $slug = 'activity-log';

    protected static ?string $navigationLabel = 'Activity log';

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('description')->searchable(),
            TextColumn::make('log_name')->label('Area')->badge(),
            TextColumn::make('event')->badge()->placeholder('Recorded'),
            TextColumn::make('causer_id')->label('Actor ID')->placeholder('System'),
            TextColumn::make('subject_type')->label('Record type'),
            TextColumn::make('subject_id')->label('Record ID'),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListActivities::route('/')];
    }
}
