<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditoriaAccion extends Model
{
    use HasFactory;

    protected $table = 'auditorias_acciones';

    public const UPDATED_AT = null;

    protected $fillable = [
        'usuario_id',
        'accion',
        'recurso',
        'recurso_id',
        'cambios',
        'ip',
        'agente_usuario',
    ];

    protected function casts(): array
    {
        return [
            'cambios' => 'array',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
