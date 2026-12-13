<?php

namespace Bench;

use Illuminate\Database\Eloquent\Model;

final class Author extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}

final class Article extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $casts = ['metadata' => 'array', 'published_at' => 'datetime', 'expires_at' => 'immutable_datetime'];

    public function author()
    {
        return $this->belongsTo(Author::class);
    }
}
