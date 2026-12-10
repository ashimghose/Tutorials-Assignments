<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\AuditLog;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // CMS-3: the email marketing list holds only people who ticked
            // "Send me occasional news and offers". Others asked only for a reply.
            Action::make('exportMarketingList')
                ->label(fn (): string => 'Download marketing list ('.self::marketingQuery()->count().')')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (): ?StreamedResponse {
                    if (! self::marketingQuery()->exists()) {
                        Notification::make()
                            ->title('Nobody on the marketing list yet')
                            ->body('None of your leads ticked "Send me occasional news and offers", so there is no one to download. Reply to each lead from the Leads list (tap the mobile number for WhatsApp).')
                            ->warning()
                            ->persistent()
                            ->send();

                        return null;
                    }

                    AuditLog::record('leads.marketing_export');

                    return response()->streamDownload(function (): void {
                        $out = fopen('php://output', 'w');
                        if ($out === false) {
                            return;
                        }
                        // UTF-8 byte order mark so Excel shows names in any script correctly.
                        fwrite($out, "\u{FEFF}");
                        fputcsv($out, ['name', 'email', 'mobile', 'section', 'signed_up']);
                        self::marketingQuery()->orderBy('id')
                            ->each(fn (Lead $lead) => fputcsv($out, [$lead->name, $lead->email, $lead->mobile, $lead->offering, $lead->created_at?->toDateString()]));
                        fclose($out);
                    }, 'marketing-list-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }

    /** @return Builder<Lead> */
    private static function marketingQuery(): Builder
    {
        return Lead::query()->where('marketing_consent', true);
    }
}
