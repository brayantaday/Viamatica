import { useState } from 'react'
import { Navigate } from 'react-router-dom'
import { useAutenticacion } from '../autenticacion/ContextoAutenticacion.js'

export default function Acceso() {
  const { estado, mensaje, iniciarSesion, reintentar } = useAutenticacion()
  const [identificador, setIdentificador] = useState('')
  const [contrasena, setContrasena] = useState('')
  const [mostrarContrasena, setMostrarContrasena] = useState(false)
  const [error, setError] = useState('')
  const [enviando, setEnviando] = useState(false)

  async function enviar(evento) {
    evento.preventDefault()
    if (enviando) return
    setError('')
    setEnviando(true)
    try {
      await iniciarSesion(identificador.trim(), contrasena)
      setContrasena('')
    } catch (fallo) {
      setError(fallo.message)
    } finally {
      setEnviando(false)
    }
  }

  if (estado === 'autenticado') return <Navigate to="/" replace />
  if (estado === 'verificando') return <main className="estado-pantalla" role="status">Verificando sesión...</main>
  if (estado === 'error') {
    return (
      <main className="estado-pantalla">
        <div className="tarjeta estado-tarjeta">
          <h1>No pudimos verificar tu sesión</h1>
          <p role="alert">{mensaje}</p>
          <button type="button" className="boton-primario" onClick={reintentar}>Reintentar</button>
        </div>
      </main>
    )
  }

  return (
    <main className="pagina-acceso">
      <section className="panel-presentacion" aria-label="Presentación">
        <div className="marca"><span className="marca-icono" aria-hidden="true">V</span> VIAMATICA</div>
        <div className="presentacion-contenido">
          <span className="etiqueta">GESTIÓN DE USUARIOS</span>
          <h1>Tu espacio de trabajo, en un solo lugar.</h1>
          <p>Accede de forma segura para administrar tu información y continuar con tus actividades.</p>
        </div>
        <p className="presentacion-pie">Plataforma de administración</p>
      </section>

      <section className="panel-formulario">
        <div className="formulario-contenedor">
          <div className="marca marca-movil"><span className="marca-icono" aria-hidden="true">V</span> VIAMATICA</div>
          <span className="etiqueta etiqueta-azul">BIENVENIDO</span>
          <h2>Iniciar sesión</h2>
          <p className="subtitulo">Ingresa tus credenciales para acceder a tu cuenta.</p>

          {mensaje && <p className="aviso" role="status">{mensaje}</p>}
          {error && <p className="error" role="alert">{error}</p>}

          <form onSubmit={enviar}>
            <label htmlFor="identificador">Usuario o correo electrónico</label>
            <input id="identificador" name="identificador" type="text" autoComplete="username"
              placeholder="Ingresa tu usuario o correo" value={identificador}
              onChange={(evento) => setIdentificador(evento.target.value)} required maxLength={120} />

            <label htmlFor="contrasena">Contraseña</label>
            <div className="campo-contrasena">
              <input id="contrasena" name="contrasena" type={mostrarContrasena ? 'text' : 'password'}
                autoComplete="current-password" placeholder="Ingresa tu contraseña" value={contrasena}
                onChange={(evento) => setContrasena(evento.target.value)} required maxLength={255} />
              <button type="button" className="mostrar-contrasena" aria-controls="contrasena"
                aria-pressed={mostrarContrasena} onClick={() => setMostrarContrasena(!mostrarContrasena)}>
                {mostrarContrasena ? 'Ocultar' : 'Mostrar'}
              </button>
            </div>

            <button type="submit" className="boton-primario" disabled={enviando}>
              {enviando ? 'Ingresando...' : 'Ingresar'}
            </button>
          </form>
          <p className="nota-seguridad">Tu sesión es personal. No compartas tus credenciales.</p>
        </div>
      </section>
    </main>
  )
}
