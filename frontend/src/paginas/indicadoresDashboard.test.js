import { test } from 'node:test'
import assert from 'node:assert/strict'
import { validarIndicadores } from './indicadoresDashboard.js'

const indicadores = {
  cuentas: { total: 4, activas: 1, inactivas: 1, bloqueadas: 1, otros_estados: 1 },
  sesiones: { vigentes: 2 },
  intentos_acceso: { rechazados: 3, fallidos: 2, bloqueados: 1 },
}

test('acepta los indicadores con el formato y totales esperados', () => {
  assert.equal(validarIndicadores(indicadores), indicadores)
})

test('rechaza datos faltantes, valores negativos y totales inconsistentes', () => {
  assert.throws(() => validarIndicadores(null), /indicadores inválidos/)
  assert.throws(() => validarIndicadores({ ...indicadores, sesiones: { vigentes: -1 } }), /indicadores inválidos/)
  assert.throws(() => validarIndicadores({ ...indicadores, cuentas: { ...indicadores.cuentas, total: 7 } }), /indicadores inválidos/)
  assert.throws(() => validarIndicadores({ ...indicadores, intentos_acceso: { ...indicadores.intentos_acceso, rechazados: 0 } }), /indicadores inválidos/)
})
