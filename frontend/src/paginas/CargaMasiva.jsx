import { useState } from 'react'
import { useAutenticacion } from '../autenticacion/ContextoAutenticacion.js'
import './Usuarios.css'
import './CargaMasiva.css'

const encabezado = 'nombres,apellidos,identificacion,fecha_nacimiento,usuario,contrasena\r\n'

function descargarPlantilla() {
  const url = URL.createObjectURL(new Blob(['\ufeff', encabezado], { type: 'text/csv;charset=utf-8' }))
  const enlace = document.createElement('a')
  enlace.href = url
  enlace.download = 'plantilla_usuarios.csv'
  enlace.click()
  URL.revokeObjectURL(url)
}

export default function CargaMasiva() {
  const { solicitarAutenticado } = useAutenticacion()
  const [archivo, setArchivo] = useState(null)
  const [resultado, setResultado] = useState(null)
  const [error, setError] = useState('')
  const [cargando, setCargando] = useState(false)

  async function enviar(evento) {
    evento.preventDefault()
    if (!archivo || cargando) return
    setCargando(true)
    setError('')
    setResultado(null)
    const datos = new FormData()
    datos.append('archivo', archivo)
    try {
      const respuesta = await solicitarAutenticado('/carga-masiva', { method: 'POST', body: datos })
      if (!Array.isArray(respuesta?.filas) || !['creados', 'omitidos', 'fallidos']
        .every((clave) => Number.isSafeInteger(respuesta[clave]) && respuesta[clave] >= 0)) {
        throw new Error('El servidor devolvió un resultado inválido. Algunas filas podrían haberse procesado; verifica antes de reintentar.')
      }
      setResultado(respuesta)
    } catch (fallo) {
      if (fallo.estado !== 401) {
        setError(`${fallo.message} Si la carga se interrumpió, algunas filas podrían haberse procesado; verifica el resultado antes de reintentar.`)
      }
    } finally {
      setCargando(false)
    }
  }

  return (
    <section className="carga-masiva" aria-labelledby="titulo-carga">
      <span className="etiqueta etiqueta-azul">ADMINISTRACIÓN</span>
      <h1 id="titulo-carga">Carga masiva de usuarios</h1>
      <p className="carga-introduccion">Descarga la plantilla, completa una persona por fila y sube el archivo para procesarlo.</p>
      <div className="tarjeta carga-panel">
        <h2>1. Descargar y completar la plantilla</h2>
        <p>La plantilla CSV contiene las columnas: nombres, apellidos, identificación, fecha de nacimiento, usuario y contraseña.</p>
        <ul>
          <li>Conserva el encabezado y el orden de las columnas. La fecha es opcional y debe tener formato AAAA-MM-DD.</li>
          <li>Usa texto para la identificación y conserva sus ceros iniciales. Al guardar como XLSX, usa una sola hoja y no incluyas fórmulas.</li>
          <li>El usuario debe tener entre 8 y 20 caracteres alfanuméricos, con una mayúscula y un número. La contraseña debe tener al menos 8 caracteres, una mayúscula y un signo, sin espacios.</li>
          <li>El archivo contiene contraseñas: trátalo como información sensible, compártelo de forma segura y elimínalo cuando ya no lo necesites.</li>
        </ul>
        <button type="button" className="boton-secundario" onClick={descargarPlantilla}>Descargar plantilla CSV</button>
      </div>
      <div className="tarjeta carga-panel">
        <h2>2. Subir archivo</h2>
        <p>Archivos CSV o XLSX de hasta 2 MB y 1000 filas. Las filas válidas se procesan individualmente; las inválidas se informan para corregirlas.</p>
        <form onSubmit={enviar}>
          <label htmlFor="archivo-carga">Archivo CSV o XLSX</label>
          <input id="archivo-carga" type="file" accept=".csv,.xlsx" required disabled={cargando}
            onChange={(evento) => { setArchivo(evento.target.files[0] ?? null); setError(''); setResultado(null) }} />
          <button type="submit" className="boton-primario" disabled={!archivo || cargando}>
            {cargando ? 'Procesando...' : 'Procesar archivo'}
          </button>
        </form>
        {error && <p className="error" role="alert">{error}</p>}
      </div>
      {resultado && (
        <div className="tarjeta carga-panel" aria-live="polite">
          <h2>Resultado de la carga</h2>
          <div className="carga-resumen">
            <p><strong>{resultado.creados}</strong> creados</p>
            <p><strong>{resultado.omitidos}</strong> omitidos</p>
            <p><strong>{resultado.fallidos}</strong> con errores</p>
          </div>
          <p>Las cuentas existentes con la misma identificación y usuario se omiten; los datos de registros eliminados y otros conflictos se reportan como errores.</p>
          {resultado.filas.length === 0 ? <p>El archivo no contenía filas de datos.</p> : (
            <div className="tabla-contenedor"><table>
              <thead><tr><th>Fila</th><th>Resultado</th><th>Detalle</th></tr></thead>
              <tbody>{resultado.filas.map((fila) => (
                <tr key={fila.fila}><td>{fila.fila}</td><td>{fila.estado}</td><td>{fila.mensajes.length ? fila.mensajes.join(' ') : 'Registrado correctamente.'}</td></tr>
              ))}</tbody>
            </table></div>
          )}
        </div>
      )}
    </section>
  )
}
