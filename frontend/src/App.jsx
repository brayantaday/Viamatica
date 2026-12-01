import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { ProveedorAutenticacion } from './autenticacion/Autenticacion.jsx'
import { useAutenticacion } from './autenticacion/ContextoAutenticacion.js'
import Acceso from './paginas/Acceso.jsx'
import AreaPrivada from './paginas/AreaPrivada.jsx'
import './App.css'

function RutaProtegida({ children }) {
  const { estado, mensaje, reintentar } = useAutenticacion()

  if (estado === 'verificando') {
    return <main className="estado-pantalla" role="status">Verificando sesión...</main>
  }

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

  return estado === 'autenticado' ? children : <Navigate to="/login" replace />
}

function App() {
  return (
    <BrowserRouter>
      <ProveedorAutenticacion>
        <Routes>
          <Route path="/login" element={<Acceso />} />
          <Route path="*" element={<RutaProtegida><AreaPrivada /></RutaProtegida>} />
        </Routes>
      </ProveedorAutenticacion>
    </BrowserRouter>
  )
}

export default App
