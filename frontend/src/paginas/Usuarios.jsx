import { useCallback, useEffect, useState } from 'react'
import { useAutenticacion } from '../autenticacion/ContextoAutenticacion.js'
import './Usuarios.css'

const inicial = {
  usuario: '', contrasena: '', estado: 'activo',
  nombres: '', apellidos: '', identificacion: '', fecha_nacimiento: '',
}

function mensajeCampo(errores, campo) {
  return errores?.[campo]?.[0]
}

function Campo({ nombre, etiqueta, valor, cambiar, errores, ayuda, ...atributos }) {
  const error = mensajeCampo(errores, nombre)
  const id = `campo-${nombre.replace('.', '-')}`
  return (
    <div className="campo-usuario">
      <label htmlFor={id}>{etiqueta}</label>
      <input id={id} value={valor} onChange={(evento) => cambiar(evento.target.value)}
        aria-invalid={!!error} aria-describedby={error ? `${id}-error` : ayuda ? `${id}-ayuda` : undefined}
        {...atributos} />
      {error ? <span id={`${id}-error`} className="error-campo">{error}</span>
        : ayuda && <span id={`${id}-ayuda`} className="ayuda-campo">{ayuda}</span>}
    </div>
  )
}

function SelectorPersona({ seleccionar, seleccionada }) {
  const { solicitarAutenticado } = useAutenticacion()
  const [buscar, setBuscar] = useState('')
  const [filtro, setFiltro] = useState('')
  const [pagina, setPagina] = useState(1)
  const [resultado, setResultado] = useState(null)
  const [error, setError] = useState('')
  const [cargando, setCargando] = useState(true)
  const [intento, setIntento] = useState(0)

  useEffect(() => {
    let vigente = true
    const parametros = new URLSearchParams({ page: String(pagina), por_pagina: '10' })
    if (filtro) parametros.set('buscar', filtro)
    solicitarAutenticado(`/personas?${parametros}`)
      .then((datos) => {
        if (!Array.isArray(datos?.data) || !Number.isInteger(datos.last_page)) throw new Error('El servidor devolvió una lista de personas inválida.')
        if (vigente) { setResultado(datos); setError(''); setCargando(false) }
      })
      .catch((fallo) => {
        if (vigente && fallo.estado !== 401) { setError(fallo.message); setCargando(false) }
      })
    return () => { vigente = false }
  }, [solicitarAutenticado, filtro, pagina, intento])

  function buscarPersonas(evento) {
    evento.preventDefault()
    setCargando(true)
    setPagina(1)
    if (filtro === buscar.trim() && pagina === 1) setIntento((actual) => actual + 1)
    setFiltro(buscar.trim())
  }

  return (
    <div className="selector-persona">
      <label htmlFor="buscar-persona">Buscar persona existente</label>
      <div className="fila-busqueda">
        <input id="buscar-persona" value={buscar} maxLength={100} onChange={(evento) => setBuscar(evento.target.value)}
          placeholder="Nombre o identificación" />
        <button type="button" className="boton-secundario" onClick={buscarPersonas}>Buscar</button>
      </div>
      {seleccionada && <p className="ayuda-campo">Seleccionada: {seleccionada.nombres} {seleccionada.apellidos} · {seleccionada.identificacion}</p>}
      {cargando ? <p role="status">Cargando personas...</p> : error ? (
        <p className="error" role="alert">{error} <button type="button" onClick={() => { setCargando(true); setIntento((n) => n + 1) }}>Reintentar</button></p>
      ) : (
        <>
          {resultado.data.length === 0 ? <p>No se encontraron personas.</p> : (
            <ul className="lista-personas">
              {resultado.data.map((persona) => (
                <li key={persona.id}>
                  <span>{persona.nombres} {persona.apellidos} · {persona.identificacion}</span>
                  {persona.usuario ? <span className="ayuda-campo">{persona.usuario.deleted_at ? 'Cuenta eliminada; identificación reservada' : 'Ya tiene cuenta'}</span> : (
                    <button type="button" className="boton-texto" onClick={() => seleccionar(persona)}>
                      {seleccionada?.id === persona.id ? 'Seleccionada' : 'Seleccionar'}
                    </button>
                  )}
                </li>
              ))}
            </ul>
          )}
          <div className="paginacion">
            <button type="button" className="boton-secundario" disabled={pagina <= 1} onClick={() => { setCargando(true); setPagina(pagina - 1) }}>Anterior</button>
            <span>Página {resultado.current_page} de {resultado.last_page}</span>
            <button type="button" className="boton-secundario" disabled={pagina >= resultado.last_page} onClick={() => { setCargando(true); setPagina(pagina + 1) }}>Siguiente</button>
          </div>
        </>
      )}
    </div>
  )
}

function FormularioUsuario({ usuario, guardar, cancelar, guardando, error }) {
  const esEdicion = !!usuario
  const [datos, setDatos] = useState(() => usuario ? {
    usuario: usuario.usuario, contrasena: '', estado: usuario.estado,
    nombres: usuario.persona?.nombres ?? '', apellidos: usuario.persona?.apellidos ?? '',
    identificacion: usuario.persona?.identificacion ?? '',
    fecha_nacimiento: usuario.persona?.fecha_nacimiento?.slice(0, 10) ?? '',
  } : inicial)
  const [tipoPersona, setTipoPersona] = useState('nueva')
  const [persona, setPersona] = useState(null)
  const [errorLocal, setErrorLocal] = useState('')
  const errores = error?.errores ?? {}
  const cambiar = (clave) => (valor) => setDatos((actual) => ({ ...actual, [clave]: valor }))

  function enviar(evento) {
    evento.preventDefault()
    setErrorLocal('')
    if (!esEdicion && tipoPersona === 'existente' && !persona) {
      setErrorLocal('Selecciona una persona que no tenga usuario.')
      return
    }

    const cuerpo = { usuario: datos.usuario.trim() }
    if (datos.contrasena) cuerpo.contrasena = datos.contrasena
    if (datos.estado !== 'bloqueado') cuerpo.estado = datos.estado
    if (!esEdicion && tipoPersona === 'existente') cuerpo.persona_id = persona.id
    else cuerpo.persona = {
      nombres: datos.nombres.trim(), apellidos: datos.apellidos.trim(),
      identificacion: datos.identificacion, fecha_nacimiento: datos.fecha_nacimiento || null,
    }
    guardar(cuerpo)
  }

  return (
    <section className="tarjeta panel-usuarios" aria-labelledby="titulo-formulario">
      <h2 id="titulo-formulario">{esEdicion ? 'Editar usuario' : 'Nuevo usuario'}</h2>
      <p className="texto-secundario">{esEdicion ? 'Actualiza los datos de la cuenta y de su persona asociada.' : 'El correo se generará automáticamente a partir del nombre y apellidos.'}</p>
      {(error || errorLocal) && <div className="error" role="alert">{errorLocal || error.message}</div>}
      <form onSubmit={enviar}>
        <div className="rejilla-formulario">
          <Campo nombre="usuario" etiqueta="Usuario" valor={datos.usuario} cambiar={cambiar('usuario')} errores={errores}
            required minLength={8} maxLength={20} pattern="(?=.*[A-Z])(?=.*[0-9])[A-Za-z0-9]{8,20}"
            title="De 8 a 20 caracteres alfanuméricos, con al menos una mayúscula y un número."
            ayuda="De 8 a 20 caracteres alfanuméricos, con mayúscula y número." />
          <Campo nombre="contrasena" etiqueta={esEdicion ? 'Nueva contraseña (opcional)' : 'Contraseña'} valor={datos.contrasena}
            cambiar={cambiar('contrasena')} errores={errores} type="password" autoComplete="new-password" required={!esEdicion}
            minLength={8} pattern="(?=.*[A-Z])(?=.*[^A-Za-z0-9\s])\S{8,}" title="Mínimo 8 caracteres, una mayúscula y un signo, sin espacios."
            ayuda="Mínimo 8 caracteres, una mayúscula y un signo; sin espacios." />
          <div className="campo-usuario">
            <label htmlFor="estado-formulario">Estado</label>
            <select id="estado-formulario" value={datos.estado} onChange={(evento) => cambiar('estado')(evento.target.value)}>
              {datos.estado === 'bloqueado' && <option value="bloqueado">Bloqueado</option>}
              <option value="activo">Activo</option><option value="inactivo">Inactivo</option>
            </select>
            {mensajeCampo(errores, 'estado') && <span className="error-campo">{mensajeCampo(errores, 'estado')}</span>}
          </div>
        </div>
        {!esEdicion && (
          <fieldset className="tipo-persona">
            <legend>Persona asociada</legend>
            <label><input type="radio" name="tipo-persona" checked={tipoPersona === 'nueva'} onChange={() => setTipoPersona('nueva')} /> Crear persona</label>
            <label><input type="radio" name="tipo-persona" checked={tipoPersona === 'existente'} onChange={() => setTipoPersona('existente')} /> Elegir persona existente</label>
          </fieldset>
        )}
        {!esEdicion && tipoPersona === 'existente' ? (
          <>
            <SelectorPersona seleccionar={setPersona} seleccionada={persona} />
            {mensajeCampo(errores, 'persona_id') && <p className="error-campo">{mensajeCampo(errores, 'persona_id')}</p>}
          </>
        ) : (
          <div className="rejilla-formulario">
            <Campo nombre="persona.nombres" etiqueta="Nombres" valor={datos.nombres} cambiar={cambiar('nombres')} errores={errores} required maxLength={60} />
            <Campo nombre="persona.apellidos" etiqueta="Apellidos" valor={datos.apellidos} cambiar={cambiar('apellidos')} errores={errores} required maxLength={60} />
            <Campo nombre="persona.identificacion" etiqueta="Identificación" valor={datos.identificacion} cambiar={cambiar('identificacion')} errores={errores}
              required inputMode="numeric" pattern="(?!.*([0-9])\1{3})[0-9]{10}" maxLength={10} title="10 dígitos, sin cuatro dígitos iguales consecutivos." />
            <Campo nombre="persona.fecha_nacimiento" etiqueta="Fecha de nacimiento (opcional)" valor={datos.fecha_nacimiento}
              cambiar={cambiar('fecha_nacimiento')} errores={errores} type="date" />
          </div>
        )}
        <div className="acciones-formulario">
          <button type="button" className="boton-secundario" onClick={cancelar} disabled={guardando}>Cancelar</button>
          <button type="submit" className="boton-primario" disabled={guardando}>{guardando ? 'Guardando...' : esEdicion ? 'Guardar cambios' : 'Crear usuario'}</button>
        </div>
      </form>
    </section>
  )
}

export default function Usuarios() {
  const { solicitarAutenticado } = useAutenticacion()
  const [buscar, setBuscar] = useState('')
  const [filtros, setFiltros] = useState({ buscar: '', estado: '' })
  const [pagina, setPagina] = useState(1)
  const [lista, setLista] = useState(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const [aviso, setAviso] = useState('')
  const [version, setVersion] = useState(0)
  const [formulario, setFormulario] = useState(null)
  const [errorFormulario, setErrorFormulario] = useState(null)
  const [guardando, setGuardando] = useState(false)
  const [detalle, setDetalle] = useState(null)
  const [confirmacion, setConfirmacion] = useState(null)
  const [accion, setAccion] = useState(null)

  const recargar = useCallback(() => { setCargando(true); setVersion((actual) => actual + 1) }, [])

  useEffect(() => {
    let vigente = true
    const parametros = new URLSearchParams({ page: String(pagina), por_pagina: '10' })
    if (filtros.buscar) parametros.set('buscar', filtros.buscar)
    if (filtros.estado) parametros.set('estado', filtros.estado)
    solicitarAutenticado(`/usuarios?${parametros}`)
      .then((datos) => {
        if (!Array.isArray(datos?.data) || !Number.isInteger(datos.last_page) || !Number.isInteger(datos.current_page)) {
          throw new Error('El servidor devolvió una lista de usuarios inválida.')
        }
        if (vigente) {
          if (pagina > datos.last_page) { setPagina(Math.max(1, datos.last_page)); return }
          setLista(datos); setError(''); setCargando(false)
        }
      })
      .catch((fallo) => { if (vigente && fallo.estado !== 401) { setLista(null); setError(fallo.message); setCargando(false) } })
    return () => { vigente = false }
  }, [solicitarAutenticado, filtros, pagina, version])

  function filtrar(evento) {
    evento.preventDefault()
    setCargando(true)
    setPagina(1)
    setFiltros((actual) => ({ ...actual, buscar: buscar.trim() }))
  }

  async function guardar(cuerpo) {
    if (guardando) return
    setGuardando(true)
    setErrorFormulario(null)
    try {
      await solicitarAutenticado(formulario.usuario ? `/usuarios/${formulario.usuario.id}` : '/usuarios', {
        method: formulario.usuario ? 'PATCH' : 'POST',
        body: JSON.stringify(cuerpo),
      })
      setAviso(formulario.usuario ? 'Usuario actualizado correctamente.' : 'Usuario creado correctamente.')
      setFormulario(null)
      setPagina(1)
      recargar()
    } catch (fallo) {
      if (fallo.estado !== 401) setErrorFormulario(fallo)
    } finally { setGuardando(false) }
  }

  async function ejecutarAccion(usuario, tipo) {
    if (accion) return
    setAccion(tipo)
    setError('')
    try {
      await solicitarAutenticado(`/usuarios/${usuario.id}`, tipo === 'eliminar'
        ? { method: 'DELETE' }
        : { method: 'PATCH', body: JSON.stringify({ estado: 'activo' }) })
      setConfirmacion(null)
      setDetalle(null)
      setAviso(tipo === 'eliminar' ? 'Usuario eliminado correctamente.' : 'Usuario desbloqueado correctamente.')
      recargar()
    } catch (fallo) {
      if (fallo.estado !== 401) setError(fallo.message)
    } finally { setAccion(null) }
  }

  return (
    <div className="usuarios">
      <div className="cabecera-usuarios">
        <div><span className="etiqueta etiqueta-azul">ADMINISTRACIÓN</span><h1>Usuarios</h1><p className="texto-secundario">Consulta y administra las cuentas de usuarios.</p></div>
        <button type="button" className="boton-primario" onClick={() => { setFormulario({}); setErrorFormulario(null); setDetalle(null); setConfirmacion(null) }}>Nuevo usuario</button>
      </div>
      {aviso && <p className="aviso" role="status">{aviso}</p>}
      {error && <p className="error" role="alert">{error}</p>}
      {formulario && <FormularioUsuario key={formulario.usuario?.id ?? 'nuevo'} usuario={formulario.usuario} guardar={guardar}
        cancelar={() => { setFormulario(null); setErrorFormulario(null) }} guardando={guardando} error={errorFormulario} />}
      {detalle && (
        <section className="tarjeta panel-usuarios">
          <div className="cabecera-usuarios"><h2>Detalle de usuario</h2><button className="boton-secundario" type="button" onClick={() => setDetalle(null)}>Cerrar</button></div>
          <dl className="detalle-usuario">
            <div><dt>Nombre</dt><dd>{detalle.persona?.nombres} {detalle.persona?.apellidos}</dd></div>
            <div><dt>Identificación</dt><dd>{detalle.persona?.identificacion}</dd></div>
            <div><dt>Usuario</dt><dd>{detalle.usuario}</dd></div>
            <div><dt>Correo</dt><dd>{detalle.correo}</dd></div>
            <div><dt>Estado</dt><dd>{detalle.estado}</dd></div>
            <div><dt>Roles</dt><dd>{detalle.roles?.map((rol) => rol.nombre).join(', ') || 'Sin roles'}</dd></div>
          </dl>
        </section>
      )}
      {confirmacion && (
        <section className="tarjeta panel-usuarios" aria-labelledby="titulo-confirmacion">
          <h2 id="titulo-confirmacion">Eliminar usuario</h2>
          <p>¿Eliminar la cuenta <strong>{confirmacion.usuario}</strong>? Se cerrarán sus sesiones; la cuenta y la persona se conservarán en el historial y sus datos quedarán reservados.</p>
          <div className="acciones-formulario">
            <button className="boton-secundario" type="button" disabled={!!accion} onClick={() => setConfirmacion(null)}>Cancelar</button>
            <button className="boton-peligro" type="button" disabled={!!accion} onClick={() => ejecutarAccion(confirmacion, 'eliminar')}>{accion ? 'Eliminando...' : 'Confirmar eliminación'}</button>
          </div>
        </section>
      )}
      <section className="tarjeta panel-usuarios" aria-label="Listado de usuarios">
        <form className="filtros-usuarios" onSubmit={filtrar}>
          <div className="campo-usuario"><label htmlFor="buscar-usuario">Buscar</label><input id="buscar-usuario" placeholder="Nombre, usuario o identificación" maxLength={100} value={buscar} onChange={(evento) => setBuscar(evento.target.value)} /></div>
          <div className="campo-usuario"><label htmlFor="filtro-estado">Estado</label><select id="filtro-estado" value={filtros.estado} onChange={(evento) => { setCargando(true); setPagina(1); setFiltros((actual) => ({ ...actual, estado: evento.target.value })) }}>
            <option value="">Todos</option><option value="activo">Activo</option><option value="inactivo">Inactivo</option><option value="bloqueado">Bloqueado</option>
          </select></div>
          <button type="submit" className="boton-secundario">Buscar</button>
        </form>
        {cargando ? <p role="status">Cargando usuarios...</p> : !lista ? (
          <button type="button" className="boton-secundario" onClick={recargar}>Reintentar</button>
        ) : lista.data.length === 0 ? <p className="texto-secundario">No se encontraron usuarios.</p> : (
          <div className="tabla-contenedor"><table>
            <thead><tr><th>Persona</th><th>Usuario y correo</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>{lista.data.map((usuario) => (
              <tr key={usuario.id}>
                <td><strong>{usuario.persona?.nombres} {usuario.persona?.apellidos}</strong><span>{usuario.persona?.identificacion}</span></td>
                <td>{usuario.usuario}<span>{usuario.correo}</span></td>
                <td><span className={`estado-usuario estado-${usuario.estado}`}>{usuario.estado}</span></td>
                <td><div className="acciones-tabla">
                  <button type="button" className="boton-texto" onClick={() => { setDetalle(usuario); setFormulario(null); setConfirmacion(null) }}>Ver</button>
                  <button type="button" className="boton-texto" onClick={() => { setFormulario({ usuario }); setErrorFormulario(null); setDetalle(null); setConfirmacion(null) }}>Editar</button>
                  {usuario.estado === 'bloqueado' && <button type="button" className="boton-texto" disabled={!!accion} onClick={() => ejecutarAccion(usuario, 'desbloquear')}>Desbloquear</button>}
                  <button type="button" className="boton-texto peligro-texto" onClick={() => { setConfirmacion(usuario); setDetalle(null); setFormulario(null) }}>Eliminar</button>
                </div></td>
              </tr>
            ))}</tbody>
          </table></div>
        )}
        {!cargando && lista && lista.last_page > 1 && <div className="paginacion">
          <button type="button" className="boton-secundario" disabled={pagina <= 1} onClick={() => { setCargando(true); setPagina(pagina - 1) }}>Anterior</button>
          <span>Página {lista.current_page} de {lista.last_page} · {lista.total} usuarios</span>
          <button type="button" className="boton-secundario" disabled={pagina >= lista.last_page} onClick={() => { setCargando(true); setPagina(pagina + 1) }}>Siguiente</button>
        </div>}
      </section>
    </div>
  )
}
