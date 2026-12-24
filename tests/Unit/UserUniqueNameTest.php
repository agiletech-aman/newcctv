<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserUniqueNameTest extends TestCase
{
    public function test_it_builds_a_lowercase_alphanumeric_name_from_a_warehouse(): void
    {
        $this->assertSame(
            'centralwarehouse01',
            User::uniqueNameFromWarehouse('Central Warehouse #01')
        );
    }
}
