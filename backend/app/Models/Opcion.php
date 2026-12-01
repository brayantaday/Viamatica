<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Opcion extends Model
{
    use HasFactory;

    protected $table = 'opciones';

    protected $fillable = [
        'nombre',
        'ruta',
        'icono',
        'orden',
        'activa',
        'opcion_padre_id',
    ];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'activa' => 'boolean',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'opcion_rol')
            ->withTimestamps();
    }

    public function opcionPadre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'opcion_padre_id');
    }

    public function opcionesHijas(): HasMany
    {
        return $this->hasMany(self::class, 'opcion_padre_id');
    }
}
