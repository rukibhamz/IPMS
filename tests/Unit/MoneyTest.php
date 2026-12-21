<?php

namespace Tests\Unit;

use App\Billing\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_decimal_conversion_and_half_up_per_line(): void
    {
        $this->assertSame(12345, Money::minor('123.45'));
        $this->assertSame('₦1,200.05', Money::show(120005));
        $line = ['quantity' => 1, 'price' => 20, 'taxable' => true];
        $this->assertSame(4, Money::totals([$line, $line], 750)['tax']);
        $this->assertSame(0, Money::totals([['taxable' => false] + $line], 750)['tax']);
    }
}
