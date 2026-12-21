<?php

namespace App\Billing;

final class Money
{
    public const RULE = 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D';

    public static function minor(string $value): int
    {
        [$whole,$fraction] = array_pad(explode('.', $value), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $n): string
    {
        return sprintf('%d.%02d', intdiv($n, 100), $n % 100);
    }

    public static function show(int $n): string
    {
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) intdiv($n, 100));

        return '₦'.$whole.($n % 100 ? sprintf('.%02d', $n % 100) : '');
    }

    public static function totals(array $items, int $vat): array
    {
        $subtotal = $tax = 0;
        foreach ($items as $item) {
            $amount = $item['price'] * $item['quantity'];
            $subtotal += $amount;
            if ($item['taxable']) {
                $tax += intdiv($amount * $vat + 5000, 10000);
            }
        }

        return ['items' => json_encode(array_values($items)), 'subtotal' => $subtotal, 'vat' => $vat, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    public static function status(object $invoice): string
    {
        return $invoice->status === 'Sent' && $invoice->due_date < today()->toDateString() ? 'Overdue' : $invoice->status;
    }
}
