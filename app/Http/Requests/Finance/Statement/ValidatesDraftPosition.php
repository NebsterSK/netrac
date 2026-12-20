<?php

namespace App\Http\Requests\Finance\Statement;

use App\Models\Finance\Statement;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * Keeps a draft as an owner's single latest statement: at most one draft per
 * owner, dated after every real statement of that owner.
 */
trait ValidatesDraftPosition
{
    abstract protected function statementOwnerId(): ?int;

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $date = Carbon::parse($this->string('date')->toString());
                $currentStatement = $this->route('statement');

                $otherStatements = Statement::query()
                    ->ownedBy($this->statementOwnerId())
                    ->when($currentStatement instanceof Statement ? $currentStatement : null, fn ($query, Statement $statement) => $query->whereKeyNot($statement->getKey()));

                if ($this->boolean('is_draft')) {
                    if ((clone $otherStatements)->where('is_draft', true)->exists()) {
                        $validator->errors()->add('is_draft', 'Only one draft is allowed.');

                        return;
                    }

                    $latestRealDate = (clone $otherStatements)->where('is_draft', false)->max('date');

                    if (is_string($latestRealDate) && $date->lte(Carbon::parse($latestRealDate))) {
                        $validator->errors()->add('is_draft', 'A draft must be dated after the latest statement.');
                    }

                    return;
                }

                $draftDate = (clone $otherStatements)->where('is_draft', true)->value('date');

                if ($draftDate instanceof DateTimeInterface && $date->gte(Carbon::parse($draftDate))) {
                    $validator->errors()->add('date', 'A statement must be dated before the existing draft.');
                }
            },
        ];
    }
}
