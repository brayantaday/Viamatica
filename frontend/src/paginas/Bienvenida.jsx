import { useAutenticacion } from '../autenticacion/ContextoAutenticacion.js'

export default function Bienvenida() {
  const { usuario } = useAutenticacion()

  return (
    <section className="tarjeta bienvenida">
      <span className="etiqueta etiqueta-azul">SESIÓN INICIADA</span>
      <h1>Hola, {usuario.persona?.nombres || usuario.usuario}</h1>
      <p>Has iniciado sesión correctamente.</p>
      <dl className="datos-usuario">
        <div><dt>Usuario</dt><dd>{usuario.usuario}</dd></div>
        <div><dt>Correo</dt><dd>{usuario.correo}</dd></div>
        <div><dt>Roles</dt><dd>{usuario.roles?.map((rol) => rol.nombre).join(', ') || 'Sin roles asignados'}</dd></div>
      </dl>
    </section>
  )
}
