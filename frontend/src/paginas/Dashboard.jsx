import { useEffect, useState } from 'react'
import { useAutenticacion } from '../autenticacion/ContextoAutenticacion.js'
import { validarIndicadores } from './indicadoresDashboard.js'
import './Dashboard.css'

function Indicador({ titulo, valor, descripcion }) {
  return (
    <article className="tarjeta indicador">
      <h2>{titulo}</h2>
      <p className="indicador-valor">{valor.toLocaleString('es')}</p>
      <p className="indicador-descripcion">{descripcion}</p>
    </article>
  )
}

export default function Dashboard() {
  const { solicitarAutenticado } = useAutenticacion()
  const [datos, setDatos] = useState(null)
  const [error, setError] = useState('')
  const [intento, setIntento] = useState(0)

  useEffect(() => {
    let vigente = true
    solicitarAutenticado('/dashboard')
      .then(validarIndicadores)
      .then((respuesta) => {
        if (vigente) {
          setDatos(respuesta)
          setError('')
        }
      })
      .catch((fallo) => {
        if (vigente && fallo.estado !== 401) {
          setDatos(null)
          setError(fallo.message)
        }
      })
    return () => { vigente = false }
  }, [solicitarAutenticado, intento])

  function reintentar() {
    setDatos(null)
    setError('')
    setIntento((actual) => actual + 1)
  }

  return (
    <section aria-labelledby="titulo-dashboard">
      <div className="dashboard-cabecera">
        <div>
          <span className="etiqueta etiqueta-azul">ADMINISTRACIÓN</span>
          <h1 id="titulo-dashboard">Dashboard</h1>
          <p>Resumen general de cuentas y actividad de acceso.</p>
        </div>
        {datos && <button type="button" className="boton-secundario" onClick={reintentar}>Actualizar</button>}
      </div>
      {error ? (
        <div className="tarjeta estado-tarjeta">
          <h2>No pudimos cargar los indicadores</h2>
          <p className="error" role="alert">{error}</p>
          <button type="button" className="boton-primario" onClick={reintentar}>Reintentar</button>
        </div>
      ) : !datos ? <p role="status">Cargando indicadores...</p> : (
        <>
          <div className="dashboard-rejilla">
            <Indicador titulo="Total de cuentas" valor={datos.cuentas.total} descripcion="Incluye administradores y usuarios." />
            <Indicador titulo="Cuentas activas" valor={datos.cuentas.activas} descripcion="Cuentas con estado activo." />
            <Indicador titulo="Cuentas inactivas" valor={datos.cuentas.inactivas} descripcion="Cuentas con estado inactivo." />
            <Indicador titulo="Cuentas bloqueadas" valor={datos.cuentas.bloqueadas} descripcion="Cuentas con estado bloqueado." />
            {datos.cuentas.otros_estados > 0 && <Indicador titulo="Otros estados" valor={datos.cuentas.otros_estados} descripcion="Cuentas con otros estados registrados." />}
            <Indicador titulo="Sesiones vigentes" valor={datos.sesiones.vigentes} descripcion="Sesiones no revocadas y sin expirar." />
            <Indicador titulo="Intentos de acceso rechazados" valor={datos.intentos_acceso.rechazados}
              descripcion={`${datos.intentos_acceso.fallidos} fallidos y ${datos.intentos_acceso.bloqueados} registrados como bloqueados.`} />
          </div>
          <p className="dashboard-nota">Los intentos son acumulados desde el inicio del registro de auditoría. Los registrados como bloqueados incluyen intentos contra cuentas bloqueadas o inactivas.</p>
        </>
      )}
    </section>
  )
}
