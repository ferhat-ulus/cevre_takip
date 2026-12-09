<?php

use App\Services\BusinessCalendar;
use App\Services\OfferFollowUpScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $scheduler = app(OfferFollowUpScheduler::class);
        DB::table('offers')
            ->whereNull('legacy_import_key')
            ->where('status', 'bekleniyor')
            ->whereNotNull('sent_date')
            ->whereNotNull('follow_up_date')
            ->orderBy('id')
            ->chunkById(100, function ($offers) use ($scheduler): void {
                foreach ($offers as $offer) {
                    $sentDate = CarbonImmutable::parse($offer->sent_date, BusinessCalendar::TIMEZONE);
                    $legacyAutomaticDate = $sentDate->addDays(7)->toDateString();

                    // Preserve user-customized dates; only migrate dates matching
                    // the former automatic seven-calendar-day suggestion.
                    if ((string) $offer->follow_up_date !== $legacyAutomaticDate) {
                        continue;
                    }

                    $tags = json_decode((string) $offer->tags, true) ?: [];
                    DB::table('offers')->where('id', $offer->id)->update([
                        'follow_up_date' => $scheduler->dueDate($sentDate->toDateString(), $tags)->toDateString(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Do not restore the former dates: some may have since been manually edited.
    }
};
