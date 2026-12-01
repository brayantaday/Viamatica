import { afterEach, test, mock } from 'node:test'
import assert from 'node:assert/strict'
import { ErrorApi, solicitarApi } from './api.js'

afterEach(() => mock.restoreAll())

test('envía el token y recibe los datos de la API', async () => {
  const fetch = mock.method(globalThis, 'fetch', async () =>
    new Response(JSON.stringify({ id: 1 }), { status: 200 }),
  )

  assert.deepEqual(await solicitarApi('/auth/usuario', { token: 'token-prueba' }), { id: 1 })
  assert.equal(fetch.mock.calls[0].arguments[0], '/api/auth/usuario')
  assert.equal(fetch.mock.calls[0].arguments[1].headers.Authorization, 'Bearer token-prueba')
})

test('presenta errores de validación devueltos por Laravel', async () => {
  mock.method(globalThis, 'fetch', async () =>
    new Response(JSON.stringify({ errors: { identificador: ['Credenciales inválidas.'] } }), { status: 422 }),
  )

  await assert.rejects(solicitarApi('/auth/login'), (error) =>
    error instanceof ErrorApi && error.estado === 422 && error.message === 'Credenciales inválidas.',
  )
})

test('conserva el estado HTTP para detectar sesiones revocadas', async () => {
  mock.method(globalThis, 'fetch', async () =>
    new Response(JSON.stringify({ message: 'Unauthenticated.' }), { status: 401 }),
  )

  await assert.rejects(solicitarApi('/auth/usuario'), (error) =>
    error instanceof ErrorApi && error.estado === 401,
  )
})

test('muestra errores de conexión sin confundirlos con sesiones vencidas', async () => {
  mock.method(globalThis, 'fetch', async () => { throw new TypeError('Network error') })

  await assert.rejects(solicitarApi('/auth/usuario'), (error) =>
    error instanceof ErrorApi && error.estado === undefined && error.message.includes('conectar'),
  )
})
