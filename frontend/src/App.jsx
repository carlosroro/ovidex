import { lazy, Suspense } from 'react'
import { Outlet, Route, Routes } from 'react-router'
import CensoProvider from './censo/CensoProvider.jsx'
import Marco from './componentes/Marco.jsx'
import ConteosProvider from './conteos/ConteosProvider.jsx'
import LotesProvider from './lotes/LotesProvider.jsx'
import MaterialProvider from './material/MaterialProvider.jsx'
import Ajustes from './pantallas/Ajustes.jsx'
import Alimentacion from './pantallas/Alimentacion.jsx'
import Conteo from './pantallas/Conteo.jsx'
import EstadoConexion from './pantallas/EstadoConexion.jsx'
import FichaAnimal from './pantallas/FichaAnimal.jsx'
import FichaMaterial from './pantallas/FichaMaterial.jsx'
import FormularioAnimal from './pantallas/FormularioAnimal.jsx'
import FormularioBaja from './pantallas/FormularioBaja.jsx'
import FormularioLote from './pantallas/FormularioLote.jsx'
import FormularioMaterial from './pantallas/FormularioMaterial.jsx'
import Inicio from './pantallas/Inicio.jsx'
import ListaLotes from './pantallas/ListaLotes.jsx'
import ListaMaterial from './pantallas/ListaMaterial.jsx'
import Login from './pantallas/Login.jsx'
import Mas from './pantallas/Mas.jsx'
import NoEncontrada from './pantallas/NoEncontrada.jsx'
import PantallaLote from './pantallas/PantallaLote.jsx'
import Rebano from './pantallas/Rebano.jsx'
import RecorridoSinFotos from './pantallas/RecorridoSinFotos.jsx'
import RutaProtegida from './sesion/RutaProtegida.jsx'

// La carga desde Excel se descarga solo al entrar en ella: lleva las
// librerías de hojas de cálculo (unos 115 kB), que el resto de la app no usa
const HistorialConteos = lazy(() => import('./pantallas/HistorialConteos.jsx'))
const DiaConteo = lazy(() => import('./pantallas/DiaConteo.jsx'))
const CargaCenso = lazy(() => import('./pantallas/CargaCenso.jsx'))

/*
 * Rutas de la app.
 * - /login va suelta, sin barra inferior.
 * - El resto cuelga de <RutaProtegida> (sin sesión, lleva al login) y de
 *   <Marco>, que pinta la barra inferior y coloca cada pantalla en su <Outlet />.
 * - <CensoProvider>, <LotesProvider> y <MaterialProvider> guardan la lista
 *   del censo, la de lotes y la de material para todas esas pantallas. Al
 *   estar dentro de <RutaProtegida>, al cerrarse la sesión desaparecen y las
 *   listas se olvidan.
 * - <ConteosProvider> guarda los conteos de hoy y lo que se ha contado sin
 *   guardar, para no perderlo al ir a otra pantalla y volver.
 */
function App() {
  return (
    <Routes>
      <Route path="login" element={<Login />} />
      <Route element={<RutaProtegida />}>
        <Route
          element={
            <CensoProvider>
              <LotesProvider>
                <ConteosProvider>
                  <MaterialProvider>
                    <Marco />
                  </MaterialProvider>
                </ConteosProvider>
              </LotesProvider>
            </CensoProvider>
          }
        >
          <Route index element={<Inicio />} />
          <Route path="rebano">
            <Route index element={<Rebano />} />
            {/* "nuevo", "sin-fotos", "baja" y "conteo" son rutas propias: React
                Router las prefiere a ":id" */}
            <Route path="nuevo" element={<FormularioAnimal />} />
            <Route path="sin-fotos" element={<RecorridoSinFotos />} />
            <Route path="baja" element={<FormularioBaja />} />
            <Route path="conteo" element={<Conteo />} />
            <Route
              path="conteo/historial"
              element={
                <Suspense fallback={<p role="status">Cargando…</p>}>
                  <Outlet />
                </Suspense>
              }
            >
              <Route index element={<HistorialConteos />} />
              <Route path=":fecha" element={<DiaConteo />} />
            </Route>
            <Route path=":id" element={<FichaAnimal />} />
            <Route path=":id/editar" element={<FormularioAnimal />} />
            <Route path=":id/baja" element={<FormularioBaja />} />
            <Route
              path=":id/baja/editar"
              element={<FormularioBaja correccion />}
            />
            {/* Pestaña Lotes. "lotes" es una ruta propia y gana a ":id" */}
            <Route path="lotes">
              <Route index element={<ListaLotes />} />
              <Route path="nuevo" element={<FormularioLote />} />
              <Route path=":loteId" element={<PantallaLote />} />
              <Route path=":loteId/editar" element={<FormularioLote />} />
            </Route>
          </Route>
          <Route path="almacen">
            <Route index element={<ListaMaterial />} />
            <Route path="alimentacion" element={<Alimentacion />} />
            <Route path="material/nuevo" element={<FormularioMaterial />} />
            <Route path="material/:id" element={<FichaMaterial />} />
            <Route
              path="material/:id/editar"
              element={<FormularioMaterial />}
            />
          </Route>
          <Route path="mas">
            <Route index element={<Mas />} />
            <Route
              path="carga"
              element={
                <Suspense fallback={<p role="status">Cargando…</p>}>
                  <CargaCenso />
                </Suspense>
              }
            />
            <Route path="ajustes" element={<Ajustes />} />
            <Route path="estado" element={<EstadoConexion />} />
          </Route>
          <Route path="*" element={<NoEncontrada />} />
        </Route>
      </Route>
    </Routes>
  )
}

export default App
