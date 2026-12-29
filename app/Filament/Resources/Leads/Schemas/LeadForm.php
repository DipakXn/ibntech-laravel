<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Models\Lead;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeadForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns([
                'lg' => 2,
            ])
            ->components([
                Section::make('Submission details')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->maxLength(50),
                        TextInput::make('company')
                            ->maxLength(255),
                        Placeholder::make('lead_source_display')
                            ->label('Lead Source')
                            ->content(fn (?Lead $record): string => $record?->lead_source ?? '')
                            ->visible(fn (?Lead $record): bool => filled($record?->lead_source)),
                        Placeholder::make('service_display')
                            ->label('Service / Plan')
                            ->content(fn (?Lead $record): string => $record?->service ?: '—'),
                        Placeholder::make('package_selected_display')
                            ->label('Selected Plan')
                            ->content(fn (?Lead $record): string => $record?->package_selected ?: '—')
                            ->visible(fn (?Lead $record): bool => $record?->form_name === 'pricing-enquire' && filled($record?->package_selected)),
                        Placeholder::make('looking_for_display')
                            ->label('What are you looking for?')
                            ->content(fn (?Lead $record): string => $record?->looking_for ?: '—')
                            ->visible(fn (?Lead $record): bool => filled($record?->looking_for) && $record?->looking_for !== $record?->service),
                        Placeholder::make('needed_service_display')
                            ->label('Which service do you need?')
                            ->content(fn (?Lead $record): string => $record?->needed_service ?: '—')
                            ->visible(fn (?Lead $record): bool => filled($record?->needed_service)),
                        Placeholder::make('resource_type_display')
                            ->label('Resource Type')
                            ->content(fn (?Lead $record): string => $record?->resource_type ?: '—')
                            ->visible(fn (?Lead $record): bool => filled($record?->resource_type)),
                        Placeholder::make('hire_when_display')
                            ->label('When do you want to hire?')
                            ->content(fn (?Lead $record): string => $record?->hire_when ?: '—')
                            ->visible(fn (?Lead $record): bool => filled($record?->hire_when)),
                        Placeholder::make('job_title_display')
                            ->label('Job Title')
                            ->content(fn (?Lead $record): string => $record?->job_title ?: '—')
                            ->visible(fn (?Lead $record): bool => filled($record?->job_title)),
                        Placeholder::make('asset_title_display')
                            ->label('Asset')
                            ->content(fn (?Lead $record): string => $record?->asset_title ?: '—')
                            ->visible(fn (?Lead $record): bool => filled($record?->asset_title)),
                        Select::make('form_name')
                            ->label('Form')
                            ->options(Lead::formOptions())
                            ->required(),
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                Lead::STATUS_NEW => 'New',
                                Lead::STATUS_SPAM => 'Spam',
                            ])
                            ->required(),
                        Textarea::make('message')
                            ->rows(4)
                            ->columnSpanFull(),
                        TextInput::make('page_url')
                            ->label('Page URL')
                            ->url()
                            ->columnSpanFull(),
                        Placeholder::make('utm_source_display')
                            ->label('UTM source')
                            ->content(fn (?Lead $record): string => $record?->utm_source ?: '—'),
                        Placeholder::make('utm_medium_display')
                            ->label('UTM medium')
                            ->content(fn (?Lead $record): string => $record?->utm_medium ?: '—'),
                        Placeholder::make('utm_campaign_display')
                            ->label('UTM campaign')
                            ->content(fn (?Lead $record): string => $record?->utm_campaign ?: '—'),
                        Placeholder::make('utm_term_display')
                            ->label('UTM term')
                            ->content(fn (?Lead $record): string => $record?->utm_term ?: '—'),
                        Placeholder::make('utm_content_display')
                            ->label('UTM content')
                            ->content(fn (?Lead $record): string => $record?->utm_content ?: '—'),
                        TextInput::make('ip_address')
                            ->label('IP Address')
                            ->maxLength(45),
                        Textarea::make('user_agent')
                            ->label('User Agent')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
