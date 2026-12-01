import { useCallback, useEffect, useState } from 'react'
import { solicitarApi } from './api.js'
import { ContextoAutenticacion } from './ContextoAutenticacion.js'

const CLAVE_SESION = 'viamatica_sesion'
function leerSesion() {
  const valor = sessionStorage.getItem(CLAVE_SESION)
  if (!valor) return null

  try {
    const sesion = JSON.parse(valor)
    if (typeof sesion.token === 'string' && sesion.token && Number.isFinite(Date.parse(sesion.expiraEn))) {
      return sesion
    }
  } catch {
    // Una sesión incompleta o corrupta no se puede restaurar.
  }

  sessionStorage.removeItem(CLAVE_SESION)
  return null
}

export function ProveedorAutenticacion({ children }) {
  const [sesion, setSesion] = useState(leerSesion)
  const [usuario, setUsuario] = useState(null)
  const [estado, setEstado] = useState(() => leerSesion() ? 'verificando' : 'anonimo')
  const [mensaje, setMensaje] = useState('')
  const [intento, setIntento] = useState(0)

  const limpiarSesion = useCallback((aviso = '') => {
    sessionStorage.removeItem(CLAVE_SESION)
    setSesion(null)
    setUsuario(null)
    setEstado('anonimo')
    setMensaje(aviso)
  }, [])

  useEffect(() => {
    if (!sesion) return

    let cancelado = false
    const restante = Date.parse(sesion.expiraEn) - Date.now()

    if (restante <= 0) {
      const temporizador = window.setTimeout(
        () => limpiarSesion('Tu sesión ha expirado. Inicia sesión nuevamente.'), 0,
      )
      return () => window.clearTimeout(temporizador)
    }

    const temporizador = window.setTimeout(
      () => limpiarSesion('Tu sesión ha expirado. Inicia sesión nuevamente.'),
      Math.min(restante, 2147483647),
    )

    solicitarApi('/auth/usuario', { token: sesion.token })
      .then((datos) => {
        if (!cancelado) {
          setUsuario(datos)
          setEstado('autenticado')
        }
      })
      .catch((error) => {
        if (cancelado) return
        if (error.estado === 401) {
          limpiarSesion('Tu sesión expiró o fue revocada. Inicia sesión nuevamente.')
        } else {
          setMensaje(error.message)
          setEstado('error')
        }
      })

    return () => {
      cancelado = true
      window.clearTimeout(temporizador)
    }
  }, [sesion, intento, limpiarSesion])

  async function iniciarSesion(identificador, contrasena) {
    const datos = await solicitarApi('/auth/login', {
      method: 'POST',
      body: JSON.stringify({ identificador, contrasena }),
    })

    if (typeof datos?.token !== 'string' || !datos.token ||
        !Number.isFinite(Date.parse(datos.expira_en)) || Date.parse(datos.expira_en) <= Date.now() ||
        !datos.usuario?.id) {
      throw new Error('El servidor devolvió una sesión inválida.')
    }

    const nuevaSesion = { token: datos.token, expiraEn: datos.expira_en }
    sessionStorage.setItem(CLAVE_SESION, JSON.stringify(nuevaSesion))
    setMensaje('')
    setUsuario(datos.usuario)
    setEstado('autenticado')
    setSesion(nuevaSesion)
  }

  async function cerrarSesion() {
    try {
      await solicitarApi('/auth/logout', { method: 'POST', token: sesion.token })
    } catch (error) {
      if (error.estado !== 401) throw error
    }
    limpiarSesion('Sesión cerrada correctamente.')
  }

  const solicitarAutenticado = useCallback(async (ruta, opciones = {}) => {
    try {
      return await solicitarApi(ruta, { ...opciones, token: sesion?.token })
    } catch (error) {
      if (error.estado === 401) {
        limpiarSesion('Tu sesión expiró o fue revocada. Inicia sesión nuevamente.')
      }
      throw error
    }
  }, [sesion, limpiarSesion])

  const reintentar = () => {
    setEstado('verificando')
    setIntento((actual) => actual + 1)
  }

  return (
    <ContextoAutenticacion.Provider value={{ estado, usuario, mensaje, iniciarSesion, cerrarSesion, reintentar, solicitarAutenticado, actualizarUsuario: setUsuario }}>
      {children}
    </ContextoAutenticacion.Provider>
  )
}
