<?php

namespace App\Http\Requests\Finance\Statement;

use App\Models\Finance\Asset;
use Illuminate\Database\Eloquent\Collection;

/**
 * A statement records one amount for every asset of its owner, keyed by asset id.
 */
trait ValidatesAssetAmounts
{
    abstract protected function statementOwnerId(): ?int;

    /** @var Collection<int, Asset>|null */
    private ?Collection $assets = null;

    /**
     * @return Collection<int, Asset>
     */
    private function assets(): Collection
    {
        $ownerId = $this->statementOwnerId();

        return $this->assets ??= $ownerId === null
            ? new Collection
            : Asset::query()->ownedBy($ownerId)->orderBy('name')->get();
    }

    /**
     * @return array<string, array<mixed>>
     */
    protected function amountRules(): array
    {
        if ($this->statementOwnerId() === null) {
            return ['amounts' => ['present', 'array']];
        }

        $assetIds = $this->assets()->map(fn (Asset $asset): int => $asset->id);

        $rules = [
            'amounts' => $assetIds->isEmpty()
                ? ['present', 'array', 'max:0']
                : ['required', 'array', 'array:'.$assetIds->implode(',')],
        ];

        foreach ($assetIds as $assetId) {
            $rules["amounts.{$assetId}"] = ['required', 'integer', 'min:0', 'max:2147483647'];
        }

        return $rules;
    }

    /**
     * Validated amounts, keyed by asset id.
     *
     * @return array<int, int|string>
     */
    public function validatedAmounts(): array
    {
        /** @var array<int, int|string> $amounts validated as an integer per asset id */
        $amounts = $this->safe()->array('amounts');

        return $amounts;
    }

    /**
     * Name each amount after its asset in error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->assets()
            ->mapWithKeys(fn (Asset $asset): array => ["amounts.{$asset->id}" => $asset->name])
            ->all();
    }
}
