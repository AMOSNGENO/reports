<?php

namespace Tests\Feature;

use App\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BranchLabelMatchingTest extends TestCase
{
    use RefreshDatabase;

    public static function labels(): array
    {
        return [
            ['BOU', 'BOU'], ['bou', 'BOU'], ['Boundless', 'BOU'], ['BOUNDLESS', 'BOU'], ['Boundless Branch', 'BOU'],
            ['KWA', 'KWA'], ['Kwamaiko', 'KWA'], ['Kwa Maiko', 'KWA'], ['KWA-MAIKO', 'KWA'],
            ['VIL', 'VIL'], ['Vill', 'VIL'], ['Village', 'VIL'], ['Village Market', 'VIL'], ['village market shop', 'VIL'],
            ['MOM', 'MOM'], ['Mombasa', 'MOM'], ['MOMBASA', 'MOM'],
            ['NAK', 'NAK'], ['Nakuru', 'NAK'],
            ['JEE', 'JEE'], ['Jeevan', 'JEE'], [' jeevan ', 'JEE'],
            ['CHE', 'CHE'], ['Chester', 'CHE'], ['CHESTER', 'CHE'], ['Chester Branch', 'CHE'],
            ['IKI', 'IKI'], ['Ikinu', 'IKI'], ['IKINU', 'IKI'], ['Ikinu Shop', 'IKI'],
        ];
    }

    #[DataProvider('labels')]
    public function test_abbreviation_and_full_name_resolve_to_the_same_branch(string $label, string $code): void
    {
        $branch = Branch::resolveLabel(Branch::where('active', true)->get(), $label);

        $this->assertNotNull($branch, "'{$label}' did not resolve to a branch.");
        $this->assertSame($code, $branch->code);
    }

    public function test_unknown_or_blank_labels_do_not_resolve(): void
    {
        $branches = Branch::where('active', true)->get();

        $this->assertNull(Branch::resolveLabel($branches, ''));
        $this->assertNull(Branch::resolveLabel($branches, 'Kisumu'));
        $this->assertNull(Branch::resolveLabel($branches, 'Branch'));
    }
}
