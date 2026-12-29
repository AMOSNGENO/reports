<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Branch extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['aliases'=>'array','daily_target'=>'decimal:2','active'=>'boolean','expected_daily_submission'=>'boolean'];
    }

    public function staff(){ return $this->hasMany(Staff::class); }

    public function dailyReports(){ return $this->hasMany(DailySalesReport::class); }

    /**
     * Every name a report may use for this branch: code, name, stored aliases and configured aliases.
     */
    public function labels(): array
    {
        return array_values(array_unique(array_filter(array_merge(
            [$this->code, $this->name],
            $this->aliases ?? [],
            config('dsr.branch_aliases.'.$this->code, []),
        ), fn ($label) => trim((string) $label) !== '')));
    }

    /** Normalised labels, used for comparison. */
    public function normalizedLabels(): array
    {
        return array_values(array_unique(array_filter(array_map([self::class, 'normalizeLabel'], $this->labels()))));
    }

    public function matchesLabel(?string $label): bool
    {
        $label = self::normalizeLabel($label);
        return $label !== '' && in_array($label, $this->normalizedLabels(), true);
    }

    /**
     * Find the branch a report label refers to, e.g. "BOU", "Boundless", "Kwa Maiko" or "Village Market Branch".
     */
    public static function resolveLabel(iterable $branches, ?string $label): ?self
    {
        if (self::normalizeLabel($label) === '') return null;
        return Collection::make($branches)->first(fn (self $branch) => $branch->matchesLabel($label));
    }

    /**
     * Case, spacing and punctuation are ignored ("Kwa-Maiko" = "kwamaiko"), as is a trailing
     * "branch", "shop", "store" or "outlet" ("Mombasa Branch" = "Mombasa").
     */
    public static function normalizeLabel(?string $label): string
    {
        $label = mb_strtolower(trim((string) $label));
        $label = preg_replace('/[\s\-_.,]*\b(branch|shop|store|outlet)\b[\s.]*$/u', '', $label) ?? $label;
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $label) ?? '';
    }
}
