<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventoAutenticacion extends Model
{
    use HasFactory;

    protected $table = 'eventos_autenticacion';

    public const UPDATED_AT = null;

    protected $fillable = [
        'usuario_id',
        'correo_intentado',
        'tipo',
        'resultado',
        'ip',
        'agente_usuario',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
