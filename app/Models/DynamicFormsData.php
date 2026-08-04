<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DynamicFormsData extends Model
{
    use HasFactory;
    protected $table = 'dynamic_forms';
    protected $fillable = [
        'form_name', 'data','user_id'
    ];

    protected $casts = [
        'data' => 'array',
    ];

    public function __get($key)
    {
        if ($key === 'data' && isset($this->attributes['data'])) {
            return json_decode($this->attributes['data'], true);
        }

        if (array_key_exists($key, $this->attributes)) {
            return $this->attributes[$key];
        }

        return parent::__get($key);
    }
}
