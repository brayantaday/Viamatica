export class ErrorApi extends Error {
  constructor(mensaje, estado, errores = {}) {
    super(mensaje)
    this.estado = estado
    this.errores = errores
  }
}

export async function solicitarApi(ruta, { token, ...opciones } = {}) {
  let respuesta

  try {
    respuesta = await fetch(`/api${ruta}`, {
      ...opciones,
      headers: {
        Accept: 'application/json',
        ...(opciones.body && !(opciones.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...opciones.headers,
      },
    })
  } catch {
    throw new ErrorApi('No se pudo conectar con el servidor. Verifica tu conexión e inténtalo nuevamente.')
  }

  let datos = null
  if (respuesta.status !== 204) {
    try {
      datos = await respuesta.json()
    } catch {
      throw new ErrorApi('El servidor devolvió una respuesta inválida.', respuesta.status)
    }
  }

  if (!respuesta.ok) {
    const mensaje = datos?.errors && Object.values(datos.errors).flat()[0]
    throw new ErrorApi(
      mensaje || datos?.mensaje || datos?.message || 'Ocurrió un error. Inténtalo nuevamente.',
      respuesta.status,
      datos?.errors,
    )
  }

  return datos
}
