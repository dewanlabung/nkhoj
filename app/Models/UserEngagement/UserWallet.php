<?php

namespace App\Models\UserEngagement;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class UserWallet extends Model
{
    protected $fillable = ['user_id', 'coins', 'total_earned', 'total_spent'];

    public function user() { return $this->belongsTo(User::class); }

    public static function forUser(int $userId): self
    {
        return self::firstOrCreate(['user_id' => $userId], ['coins' => 0, 'total_earned' => 0, 'total_spent' => 0]);
    }

    /** Checks and takes the coins in one query, so the same coins cannot be spent twice. */
    public function spend(int $amount): bool
    {
        $paid = static::whereKey($this->id)->where('coins', '>=', $amount)->update([
            'coins'       => DB::raw('coins - ' . $amount),
            'total_spent' => DB::raw('total_spent + ' . $amount),
        ]);
        if ($paid) $this->refresh();

        return (bool) $paid;
    }

    public function earn(int $amount): void
    {
        $this->increment('coins', $amount);
        $this->increment('total_earned', $amount);
    }
}
