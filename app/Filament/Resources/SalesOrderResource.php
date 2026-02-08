<?php

namespace App\Filament\Resources;

use App\Enums\SalesOrderStatusEnum;
use App\Filament\Resources\SalesOrderResource\Pages;
use App\Models\SalesOrder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesOrderResource extends Resource
{
    protected static ?string $model = SalesOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'so_number';

    #[\Override]
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Sales Order Details')
                    ->schema([
                        Forms\Components\Select::make('client_id')
                            ->relationship('client', 'client_name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->columnSpan(2),
                        
                        Forms\Components\Select::make('quote_id')
                            ->relationship('quote', 'quote_number')
                            ->searchable()
                            ->preload()
                            ->live(),
                        
                        Forms\Components\TextInput::make('so_number')
                            ->label('SO Number')
                            ->required()
                            ->maxLength(100)
                            ->unique(ignoreRecord: true),
                        
                        Forms\Components\DatePicker::make('order_date')
                            ->required()
                            ->default(now())
                            ->native(false),
                        
                        Forms\Components\DatePicker::make('expected_delivery_date')
                            ->native(false)
                            ->after('order_date'),
                        
                        Forms\Components\Select::make('status_id')
                            ->label('Status')
                            ->options(SalesOrderStatusEnum::forSelect())
                            ->required()
                            ->default(SalesOrderStatusEnum::PENDING->value),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Sales Order Items')
                    ->schema([
                        Forms\Components\Placeholder::make('items_notice')
                            ->content('Sales order items will be managed through a separate interface once the sales_order_items table is created.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Totals')
                    ->schema([
                        Forms\Components\TextInput::make('subtotal')
                            ->numeric()
                            ->prefix('$')
                            ->required()
                            ->default(0)
                            ->minValue(0),
                        
                        Forms\Components\TextInput::make('tax_total')
                            ->numeric()
                            ->prefix('$')
                            ->required()
                            ->default(0)
                            ->minValue(0),
                        
                        Forms\Components\TextInput::make('discount_amount')
                            ->numeric()
                            ->prefix('$')
                            ->default(0)
                            ->minValue(0),
                        
                        Forms\Components\TextInput::make('discount_percent')
                            ->numeric()
                            ->suffix('%')
                            ->default(0)
                            ->minValue(0)
                            ->maxValue(100),
                        
                        Forms\Components\TextInput::make('total_amount')
                            ->numeric()
                            ->prefix('$')
                            ->required()
                            ->default(0)
                            ->minValue(0),
                    ])
                    ->columns(3),
                
                Forms\Components\Section::make('Additional Information')
                    ->schema([
                        Forms\Components\Textarea::make('notes')
                            ->maxLength(65535)
                            ->columnSpan(2),
                        
                        Forms\Components\Textarea::make('terms_and_conditions')
                            ->maxLength(65535)
                            ->columnSpan(2),
                    ])
                    ->collapsed(),
            ]);
    }

    #[\Override]
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('so_number')
                    ->label('SO Number')
                    ->searchable()
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('client.client_name')
                    ->searchable()
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('order_date')
                    ->date()
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('status_id')
                    ->label('Status')
                    ->formatStateUsing(fn ($state) => SalesOrderStatusEnum::forSelect()[$state] ?? 'Unknown')
                    ->badge()
                    ->colors([
                        'secondary' => SalesOrderStatusEnum::PENDING->value,
                        'info' => SalesOrderStatusEnum::CONFIRMED->value,
                        'warning' => SalesOrderStatusEnum::PROCESSING->value,
                        'success' => SalesOrderStatusEnum::COMPLETED->value,
                        'danger' => SalesOrderStatusEnum::CANCELLED->value,
                    ]),
                
                Tables\Columns\TextColumn::make('total_amount')
                    ->money('USD')
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('expected_delivery_date')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status_id')
                    ->options(SalesOrderStatusEnum::forSelect())
                    ->label('Status'),
                
                Tables\Filters\Filter::make('order_date')
                    ->form([
                        Forms\Components\DatePicker::make('order_from')
                            ->label('Order Date From'),
                        Forms\Components\DatePicker::make('order_until')
                            ->label('Order Date Until'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['order_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('order_date', '>=', $date),
                            )
                            ->when(
                                $data['order_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('order_date', '<=', $date),
                            );
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('pdf')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (SalesOrder $record): string => route('sales-orders.pdf', $record))
                    ->openUrlInNewTab()
                    ->visible(fn () => false), // Hide until PDF generation is implemented
                Tables\Actions\Action::make('convert_to_invoice')
                    ->icon('heroicon-o-document-text')
                    ->requiresConfirmation()
                    ->action(function (SalesOrder $record) {
                        try {
                            \DB::transaction(function () use ($record) {
                                // Create invoice from sales order
                                $invoice = \App\Models\Invoice::create([
                                    'client_id' => $record->client_id,
                                    'invoice_number' => 'INV-' . now()->format('Ymd') . '-' . str_pad(\App\Models\Invoice::count() + 1, 4, '0', STR_PAD_LEFT),
                                    'invoice_date' => now(),
                                    'due_date' => now()->addDays(30),
                                    'invoice_status_id' => \App\Enums\InvoiceStatusEnum::DRAFT->value,
                                    'subtotal' => $record->subtotal,
                                    'tax_total' => $record->tax_total,
                                    'discount_total' => $record->discount_total,
                                    'total_amount' => $record->total_amount,
                                    'notes' => 'Converted from Sales Order: ' . $record->order_number,
                                ]);

                                // Copy line items
                                foreach ($record->items as $item) {
                                    $invoice->items()->create([
                                        'product_id' => $item->product_id,
                                        'description' => $item->description,
                                        'quantity' => $item->quantity,
                                        'unit_price' => $item->unit_price,
                                        'tax_rate_id' => $item->tax_rate_id,
                                        'discount_amount' => $item->discount_amount,
                                        'line_total' => $item->line_total,
                                    ]);
                                }

                                // Update sales order status
                                $record->update([
                                    'status_id' => \App\Enums\SalesOrderStatusEnum::INVOICED->value,
                                ]);

                                // Fire event
                                event(new \App\Events\SalesOrderConverted($record, $invoice));
                            });

                            \Filament\Notifications\Notification::make()
                                ->success()
                                ->title('Sales Order Converted')
                                ->body('Invoice created successfully from sales order.')
                                ->send();
                        } catch (\Exception $e) {
                            \Filament\Notifications\Notification::make()
                                ->danger()
                                ->title('Conversion Failed')
                                ->body('Failed to convert sales order to invoice: ' . $e->getMessage())
                                ->send();
                        }
                    })
                    ->visible(fn (SalesOrder $record): bool => $record->status_id === SalesOrderStatusEnum::COMPLETED->value),
                Tables\Actions\Action::make('confirm_order')
                    ->icon('heroicon-o-check-circle')
                    ->requiresConfirmation()
                    ->action(function (SalesOrder $record) {
                        $record->update([
                            'status_id' => SalesOrderStatusEnum::CONFIRMED->value,
                            'confirmed_at' => now(),
                            'confirmed_by' => auth()->id(),
                        ]);
                    })
                    ->visible(fn (SalesOrder $record): bool => $record->status_id === SalesOrderStatusEnum::PENDING->value),
            ])
            ->bulkActions([
                Filament\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('order_date', 'desc');
    }

    #[\Override]
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    #[\Override]
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalesOrders::route('/'),
            'create' => Pages\CreateSalesOrder::route('/create'),
            'edit' => Pages\EditSalesOrder::route('/{record}/edit'),
            'view' => Pages\ViewSalesOrder::route('/{record}'),
        ];
    }

    #[\Override]
    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::where('status_id', SalesOrderStatusEnum::PENDING->value)->count();
        return $count === 0 ? null : (string) $count;
    }
}
