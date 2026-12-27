<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['birth_date', 'phone', 'street', 'house_number', 'postal_code', 'city'])]
class Profile extends Model
{
    protected function casts(): array
    {
        return ['birth_date' => 'immutable_date'];
    }

    /** Anschrift in zwei Zeilen, fehlende Teile fallen weg. */
    public function address(): ?string
    {
        $line = fn (?string ...$parts) => implode(' ', array_filter($parts, filled(...)));

        return implode("\n", array_filter([
            $line($this->street, $this->house_number),
            $line($this->postal_code, $this->city),
        ])) ?: null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
