import { useEffect, useState } from 'react'
import { useAutenticacion } from '../autenticacion/ContextoAutenticacion.js'
import './Usuarios.css'

function datosFormulario(perfil) {
  return {
    usuario: perfil.usuario,
    nombres: perfil.persona.nombres,
    apellidos: perfil.persona.apellidos,
    fecha_nacimiento: perfil.persona.fecha_nacimiento?.slice(0, 10) ?? '',
  }
}

function CampoPerfil({ nombre, etiqueta, valor, cambiar, errores, ayuda, ...atributos }) {
  const error = errores?.[nombre]?.[0]
  const id = `perfil-${nombre}`

  return (
    <div className="campo-usuario">
      <label htmlFor={id}>{etiqueta}</label>
      <input id={id} value={valor} onChange={(evento) => cambiar(nombre, evento.target.value)}
        aria-invalid={!!error} aria-describedby={error ? `${id}-error` : ayuda ? `${id}-ayuda` : undefined}
        {...atributos} />
      {error ? <span id={`${id}-error`} className="error-campo">{error}</span>
        : ayuda && <span id={`${id}-ayuda`} className="ayuda-campo">{ayuda}</span>}
    </div>
  )
}

export default function Perfil() {
  const { solicitarAutenticado, actualizarUsuario } = useAutenticacion()
  const [perfil, setPerfil] = useState(null)
  const [datos, setDatos] = useState(null)
  const [errorCarga, setErrorCarga] = useState('')
  const [errorGuardado, setErrorGuardado] = useState(null)
  const [aviso, setAviso] = useState('')
  const [guardando, setGuardando] = useState(false)
  const [intento, setIntento] = useState(0)

  useEffect(() => {
    let vigente = true
    solicitarAutenticado('/perfil')
      .then((respuesta) => {
        if (!respuesta?.persona || typeof respuesta.usuario !== 'string') {
          throw new Error('El servidor devolvió un perfil inválido.')
        }
        if (vigente) {
          setPerfil(respuesta)
          setDatos(datosFormulario(respuesta))
          setErrorCarga('')
        }
      })
      .catch((error) => {
        if (vigente && error.estado !== 401) setErrorCarga(error.message)
      })

    return () => { vigente = false }
  }, [solicitarAutenticado, intento])

  function cambiar(nombre, valor) {
    setDatos((actual) => ({ ...actual, [nombre]: valor }))
    setAviso('')
  }

  async function guardar(evento) {
    evento.preventDefault()
    if (guardando) return
    setGuardando(true)
    setErrorGuardado(null)
    setAviso('')
    try {
      const actualizado = await solicitarAutenticado('/perfil', {
        method: 'PUT',
        body: JSON.stringify({
          usuario: datos.usuario.trim(),
          nombres: datos.nombres.trim(),
          apellidos: datos.apellidos.trim(),
          fecha_nacimiento: datos.fecha_nacimiento || null,
        }),
      })
      if (!actualizado?.persona || typeof actualizado.usuario !== 'string') {
        throw new Error('El servidor devolvió un perfil inválido. Recarga para comprobar los cambios.')
      }
      setPerfil(actualizado)
      setDatos(datosFormulario(actualizado))
      actualizarUsuario(actualizado)
      setAviso('Tu perfil se actualizó correctamente.')
    } catch (error) {
      if (error.estado !== 401) setErrorGuardado(error)
    } finally {
      setGuardando(false)
    }
  }

  if (errorCarga) {
    return (
      <section className="tarjeta panel-usuarios">
        <h1>Mi perfil</h1>
        <p className="error" role="alert">{errorCarga}</p>
        <button type="button" className="boton-secundario" onClick={() => { setErrorCarga(''); setIntento((actual) => actual + 1) }}>Reintentar</button>
      </section>
    )
  }
  if (!perfil || !datos) return <p role="status">Cargando perfil...</p>

  return (
    <section className="tarjeta panel-usuarios" aria-labelledby="titulo-perfil">
      <span className="etiqueta etiqueta-azul">MI CUENTA</span>
      <h1 id="titulo-perfil">Mi perfil</h1>
      <p className="texto-secundario">Consulta y actualiza tus datos personales.</p>
      {aviso && <p className="aviso" role="status">{aviso}</p>}
      {errorGuardado && <p className="error" role="alert">{errorGuardado.message}</p>}
      <form onSubmit={guardar}>
        <div className="rejilla-formulario">
          <CampoPerfil nombre="usuario" etiqueta="Usuario" valor={datos.usuario} cambiar={cambiar} errores={errorGuardado?.errores}
            required minLength={8} maxLength={20} pattern="(?=.*[A-Z])(?=.*[0-9])[A-Za-z0-9]{8,20}"
            title="De 8 a 20 caracteres alfanuméricos, con al menos una mayúscula y un número."
            ayuda="De 8 a 20 caracteres alfanuméricos, con mayúscula y número." />
          <div className="campo-usuario">
            <label htmlFor="perfil-correo">Correo</label>
            <input id="perfil-correo" value={perfil.correo} readOnly aria-describedby="perfil-correo-ayuda" />
            <span id="perfil-correo-ayuda" className="ayuda-campo">Solo lectura</span>
          </div>
          <CampoPerfil nombre="nombres" etiqueta="Nombres" valor={datos.nombres} cambiar={cambiar} errores={errorGuardado?.errores} required maxLength={60} />
          <CampoPerfil nombre="apellidos" etiqueta="Apellidos" valor={datos.apellidos} cambiar={cambiar} errores={errorGuardado?.errores} required maxLength={60} />
          <div className="campo-usuario">
            <label htmlFor="perfil-identificacion">Identificación</label>
            <input id="perfil-identificacion" value={perfil.persona.identificacion} readOnly aria-describedby="perfil-identificacion-ayuda" />
            <span id="perfil-identificacion-ayuda" className="ayuda-campo">Solo lectura</span>
          </div>
          <CampoPerfil nombre="fecha_nacimiento" etiqueta="Fecha de nacimiento (opcional)" valor={datos.fecha_nacimiento}
            cambiar={cambiar} errores={errorGuardado?.errores} type="date" />
        </div>
        <p className="ayuda-campo">El correo y la identificación son de solo lectura.</p>
        <div className="acciones-formulario">
          <button type="button" className="boton-secundario" disabled={guardando}
            onClick={() => { setDatos(datosFormulario(perfil)); setErrorGuardado(null); setAviso('') }}>Restablecer</button>
          <button type="submit" className="boton-primario" disabled={guardando}>{guardando ? 'Guardando...' : 'Guardar cambios'}</button>
        </div>
      </form>
    </section>
  )
}
