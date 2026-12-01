export function validarIndicadores(datos) {
  const valores = [
    datos?.cuentas?.total, datos?.cuentas?.activas, datos?.cuentas?.inactivas,
    datos?.cuentas?.bloqueadas, datos?.cuentas?.otros_estados,
    datos?.sesiones?.vigentes, datos?.intentos_acceso?.rechazados,
    datos?.intentos_acceso?.fallidos, datos?.intentos_acceso?.bloqueados,
  ]

  if (!valores.every((valor) => Number.isSafeInteger(valor) && valor >= 0)
    || datos.cuentas.total !== datos.cuentas.activas + datos.cuentas.inactivas
      + datos.cuentas.bloqueadas + datos.cuentas.otros_estados
    || datos.intentos_acceso.rechazados !== datos.intentos_acceso.fallidos + datos.intentos_acceso.bloqueados) {
    throw new Error('El servidor devolvió indicadores inválidos.')
  }

  return datos
}
