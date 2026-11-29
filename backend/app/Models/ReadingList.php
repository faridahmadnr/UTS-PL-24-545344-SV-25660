<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadingList extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'book_id',
        'note',
    ];

    /**
     * Pengguna pemilik item daftar bacaan.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Buku yang disimpan dalam daftar bacaan.
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
