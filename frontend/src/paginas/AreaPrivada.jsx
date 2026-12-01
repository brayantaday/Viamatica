import { useEffect, useState } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import { useAutenticacion } from '../autenticacion/ContextoAutenticacion.js'
import Bienvenida from './Bienvenida.jsx'
import Usuarios from './Usuarios.jsx'
import Perfil from './Perfil.jsx'
import Dashboard from './Dashboard.jsx'
import CargaMasiva from './CargaMasiva.jsx'

export default function AreaPrivada() {
  const { solicitarAutenticado, cerrarSesion } = useAutenticacion()
  const [menu, setMenu] = useState(null)
  const [error, setError] = useState('')
  const [errorSalida, setErrorSalida] = useState('')
  const [cerrando, setCerrando] = useState(false)
  const [intento, setIntento] = useState(0)
  const { pathname } = useLocation()

  useEffect(() => {
    let cancelado = false
    solicitarAutenticado('/menu')
      .then((respuesta) => {
        if (!Array.isArray(respuesta?.data) || !respuesta.data.every(
          (opcion) => Number.isInteger(opcion.id) && typeof opcion.nombre === 'string'
            && typeof opcion.ruta === 'string' && opcion.ruta.startsWith('/')
            && !opcion.ruta.startsWith('//'),
        )) {
          throw new Error('El servidor devolvió un menú inválido.')
        }
        if (!cancelado) {
          setMenu(respuesta.data)
          setError('')
        }
      })
      .catch((fallo) => {
        if (!cancelado && fallo.estado !== 401) setError(fallo.message)
      })

    return () => { cancelado = true }
  }, [solicitarAutenticado, intento])

  async function salir() {
    setErrorSalida('')
    setCerrando(true)
    try {
      await cerrarSesion()
    } catch (fallo) {
      setErrorSalida(fallo.message)
    } finally {
      setCerrando(false)
    }
  }

  const opcionActual = menu?.find((opcion) => opcion.ruta === pathname)

  return (
    <div className="pagina-interna">
      <header className="barra-superior">
        <div className="marca marca-oscura"><span className="marca-icono" aria-hidden="true">V</span> VIAMATICA</div>
        <button type="button" className="boton-secundario" disabled={cerrando} onClick={salir}>
          {cerrando ? 'Cerrando...' : 'Cerrar sesión'}
        </button>
      </header>
      <div className="area-privada">
        <nav className="navegacion" aria-label="Menú principal">
          <span className="navegacion-titulo">MENÚ PRINCIPAL</span>
          {menu?.map((opcion) => (
            <NavLink key={opcion.id} to={opcion.ruta} end
              className={({ isActive }) => `enlace-menu${isActive ? ' enlace-menu-activo' : ''}`}>
              {opcion.nombre}
            </NavLink>
          ))}
          {menu?.length === 0 && <p className="menu-vacio">No tienes opciones asignadas.</p>}
        </nav>
        <main className="contenido-interno">
          {errorSalida && <p className="error" role="alert">{errorSalida}</p>}
          {error ? (
            <section className="tarjeta estado-tarjeta">
              <h1>No pudimos cargar el menú</h1>
              <p role="alert">{error}</p>
              <button type="button" className="boton-primario" onClick={() => { setError(''); setIntento((actual) => actual + 1) }}>
                Reintentar
              </button>
            </section>
          ) : !menu ? <p role="status">Cargando menú...</p>
            : !opcionActual ? (
              <section className="tarjeta bienvenida">
                <h1>Opción no disponible</h1>
                <p>No tienes esta opción asignada o no está disponible.</p>
              </section>
            ) : pathname === '/' ? <Bienvenida />
              : pathname === '/usuarios' ? <Usuarios />
              : pathname === '/mi-perfil' ? <Perfil />
              : pathname === '/dashboard' ? <Dashboard />
              : pathname === '/carga-masiva' ? <CargaMasiva />
              : (
                <section className="tarjeta bienvenida">
                  <span className="etiqueta etiqueta-azul">PRÓXIMAMENTE</span>
                  <h1>{opcionActual.nombre}</h1>
                  <p>Esta sección aún está en desarrollo.</p>
                </section>
              )}
        </main>
      </div>
    </div>
  )
}
