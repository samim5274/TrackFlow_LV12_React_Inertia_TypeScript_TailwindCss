<?php

namespace App\Services\Analytics;

use App\Models\ExchangeRate;

/** Converts with the rates the owner entered. A missing rate is reported, never guessed. */
class CurrencyConverter
{
    /** @var array<string, array<string, float>> pair => date => rate, newest first */
    private array $rates = [];

    /** @var array<string, string> pair => first day without a rate */
    private array $missing = [];

    public function __construct(private readonly string $to)
    {
        foreach (ExchangeRate::query()->where('quote', $to)->orWhere('currency', $to)->orderByDesc('date')->get() as $row) {
            $date = substr($row->date, 0, 10);
            // The rate in the wanted direction wins over the inverse of the opposite one.
            if ($row->quote === $to) {
                $this->rates[$row->currency][$date] = (float) $row->rate;
            } else {
                $this->rates[$row->quote][$date] ??= 1 / (float) $row->rate;
            }
        }
        foreach ($this->rates as &$dates) {
            krsort($dates);
        }
    }

    public function convert(float $amount, string $currency, string $date): ?float
    {
        if ($currency === $this->to) {
            return $amount;
        }
        foreach ($this->rates[$currency] ?? [] as $from => $rate) {
            if ($from <= $date) {
                return $amount * $rate;
            }
        }
        $this->missing[$currency] = min($this->missing[$currency] ?? $date, $date);

        return null;
    }

    /** @return list<array{currency:string, quote:string, date:string}> */
    public function missing(): array
    {
        return array_map(fn ($currency, $date) => ['currency' => $currency, 'quote' => $this->to, 'date' => $date], array_keys($this->missing), $this->missing);
    }
}
