<?php

namespace App\Services\Analytics;

use App\Models\AdSpend;
use App\Models\Website;
use Illuminate\Validation\ValidationException;

/** Reads ad spend from a CSV file with a header row. Either every line is saved or none is. */
class AdSpendImporter
{
    private const MAX_ROWS = 5000;

    /** @return int Lines saved. Importing the same day, platform and campaign again replaces the amount. */
    public function import(Website $website, string $path): int
    {
        $file = fopen($path, 'r');
        $first = (string) fgets($file);
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $columns = array_map(fn ($name) => strtolower(trim($name)), str_getcsv(preg_replace('/^\xEF\xBB\xBF/', '', $first), $separator, escape: ''));
        if ($absent = array_diff(['date', 'platform', 'amount'], $columns)) {
            fclose($file);
            $this->refuse(__('The first line must name the columns. Missing: :columns.', ['columns' => implode(', ', $absent)]));
        }

        $rows = [];
        $errors = [];
        for ($line = 2; ($cells = fgetcsv($file, separator: $separator, escape: '')) !== false; $line++) {
            if ($cells === [null] || trim(implode('', $cells)) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                $errors = [__('A file may have at most :max lines.', ['max' => self::MAX_ROWS])];
                break;
            }
            $row = array_combine($columns, array_map(fn ($v) => trim((string) $v), array_pad(array_slice($cells, 0, count($columns)), count($columns), '')));
            $row = [
                'website_id' => $website->id,
                'date' => $row['date'],
                'platform' => self::platform($row['platform']),
                'campaign' => mb_substr($row['campaign'] ?? '', 0, 150),
                'currency' => strtoupper(($row['currency'] ?? '') ?: $website->currency),
                // Only commas that group digits (1,250.50 or 1,25,000). "12,50" could mean 12.5, so it is refused.
                'amount' => preg_match('/^\d{1,3}(,\d{2,3})*,\d{3}(\.\d+)?$/', $row['amount']) ? str_replace(',', '', $row['amount']) : $row['amount'],
            ];
            $wrong = match (true) {
                ! checkdate(...array_map(intval(...), preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $row['date'], $m) ? [$m[2], $m[3], $m[1]] : [0, 0, 0])) => 'date',
                ! in_array($row['platform'], AdSpend::PLATFORMS, true) => 'platform',
                ! preg_match('/^[A-Z]{3}$/', $row['currency']) => 'currency',
                ! preg_match('/^\d{1,13}(\.\d+)?$/', $row['amount']) => 'amount',
                default => null,
            };
            if ($wrong) {
                $errors[] = __('Line :line: check the :column.', ['line' => $line, 'column' => $wrong]);
            } else {
                $row['amount'] = round((float) $row['amount'], 2);
                $rows[mb_strtolower("{$row['date']}|{$row['platform']}|{$row['campaign']}")][] = $row;
            }
        }
        fclose($file);
        if ($errors) {
            $this->refuse(implode(' ', array_slice($errors, 0, 5)).(count($errors) > 5 ? ' …' : ''));
        }
        if (! $rows) {
            $this->refuse(__('The file has no lines to import.'));
        }

        // Exports often have several lines per campaign, one for each ad. They are added up.
        $merged = [];
        foreach ($rows as $same) {
            if (count(array_unique(array_column($same, 'currency'))) > 1) {
                $this->refuse(__(':date, :platform: one campaign cannot have two currencies.', ['date' => $same[0]['date'], 'platform' => $same[0]['platform']]));
            }
            $merged[] = ['amount' => round(array_sum(array_column($same, 'amount')), 2)] + $same[0];
        }
        AdSpend::query()->getConnection()->transaction(function () use ($merged) {
            foreach (array_chunk($merged, 500) as $chunk) {
                AdSpend::query()->upsert($chunk, ['website_id', 'date', 'platform', 'campaign'], ['currency', 'amount']);
            }
        });

        return count($merged);
    }

    private static function platform(string $name): string
    {
        $key = str_replace([' ', '-'], '_', strtolower($name));

        return ['facebook' => 'meta', 'instagram' => 'meta', 'facebook_ads' => 'meta', 'meta_ads' => 'meta', 'google' => 'google_ads', 'adwords' => 'google_ads', 'tiktok_ads' => 'tiktok', 'snap' => 'snapchat', 'snapchat_ads' => 'snapchat'][$key] ?? $key;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
