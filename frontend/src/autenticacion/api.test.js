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
    error instanceof ErrorApi && error.estado === 422 && error.message === 'Credenciales inválidas.'
      && error.errores.identificador[0] === 'Credenciales inválidas.',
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

test('envía los datos de usuario en formato JSON', async () => {
  const fetch = mock.method(globalThis, 'fetch', async () =>
    new Response(JSON.stringify({ id: 8 }), { status: 201 }),
  )
  const cuerpo = { usuario: 'Usuario123', persona_id: 9, contrasena: 'Prueba1!' }

  assert.deepEqual(await solicitarApi('/usuarios', {
    method: 'POST', token: 'token-prueba', body: JSON.stringify(cuerpo),
  }), { id: 8 })
  const opciones = fetch.mock.calls[0].arguments[1]
  assert.equal(opciones.method, 'POST')
  assert.equal(opciones.headers['Content-Type'], 'application/json')
  assert.deepEqual(JSON.parse(opciones.body), cuerpo)
})

test('acepta respuestas sin contenido al eliminar usuarios', async () => {
  mock.method(globalThis, 'fetch', async () => new Response(null, { status: 204 }))

  assert.equal(await solicitarApi('/usuarios/8', { method: 'DELETE' }), null)
})

test('conserva los errores de los campos anidados', async () => {
  mock.method(globalThis, 'fetch', async () =>
    new Response(JSON.stringify({ errors: { 'persona.identificacion': ['Identificación duplicada.'] } }), { status: 422 }),
  )

  await assert.rejects(solicitarApi('/usuarios'), (error) =>
    error.errores['persona.identificacion'][0] === 'Identificación duplicada.',
  )
})

test('envía archivos multipart sin fijar manualmente el límite de contenido', async () => {
  const fetch = mock.method(globalThis, 'fetch', async () =>
    new Response(JSON.stringify({ creados: 0 }), { status: 200 }),
  )
  const archivo = new FormData()
  archivo.append('archivo', new Blob(['nombres'], { type: 'text/csv' }), 'plantilla.csv')
  await solicitarApi('/carga-masiva', { method: 'POST', token: 'token-prueba', body: archivo })
  const opciones = fetch.mock.calls[0].arguments[1]
  assert.equal(opciones.body, archivo)
  assert.equal(opciones.headers['Content-Type'], undefined)
})
