import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { RefreshCw, Save } from 'lucide-react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { ErrorApi } from '../api/cliente.js'
import { obtenerMaterial } from '../api/materiales.js'
import AreaTexto from '../componentes/AreaTexto.jsx'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import CampoFechaPrecision from '../componentes/CampoFechaPrecision.jsx'
import CampoNumero from '../componentes/CampoNumero.jsx'
import CampoSeleccion from '../componentes/CampoSeleccion.jsx'
import CampoTexto from '../componentes/CampoTexto.jsx'
import DialogoConfirmar from '../componentes/DialogoConfirmar.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import CampoPrecio from '../material/CampoPrecio.jsx'
import { useMaterial } from '../material/contexto.js'
import {
  camposDesdeDatos,
  DATOS_VACIOS,
  datosDesdeCampos,
  erroresDesdeApi,
  validarDatos,
} from '../material/datosFormulario.js'
import { camposDeMaterial } from '../material/envio.js'
import {
  buscarNombreRepetido,
  ubicacionesDe,
} from '../material/filtrarMateriales.js'
import { useGuardarMaterial } from '../material/useGuardarMaterial.js'
import { juntarEstados } from '../utilidades/estados.js'
import { sinEspacios } from '../utilidades/texto.js'
import './FormularioMaterial.css'

// Orden de los campos en pantalla: el foco va al primero que tenga error
const ORDEN_CAMPOS = [
  'nombre',
  'categoria',
  'cantidad',
  'ubicacion',
  'estado',
  'precision_compra',
  'fecha_compra',
  'precio_unitario',
  'notas',
]

const ETIQUETAS_COMPRA = {
  fecha: 'Fecha de compra',
  mes: 'Mes de compra',
  anio: 'Año de compra',
}

/*
 * Alta (/almacen/material/nuevo) y edición (/almacen/material/:id/editar) de
 * un material. El contenido lleva key: al pasar de uno a otro empieza de cero.
 */
function FormularioMaterial() {
  const { id } = useParams()
  return <ContenidoFormulario key={id ?? 'nuevo'} id={id ?? null} />
}

function ContenidoFormulario({ id }) {
  const edicion = id !== null
  const navigate = useNavigate()
  const { state } = useLocation()
  const {
    materiales,
    estado: estadoLista,
    opciones,
    estadoOpciones,
    recargar,
    guardarEnMaterial,
  } = useMaterial()
  const { id: idMaterial, guardar } = useGuardarMaterial(id)

  // La búsqueda del Almacén viaja con la navegación, para poder volver a ella
  const busquedaMaterial = state?.busquedaMaterial ?? ''
  const estadoNavegacion = { busquedaMaterial }
  const volverA = edicion
    ? `/almacen/material/${id}`
    : `/almacen${busquedaMaterial && `?${busquedaMaterial}`}`

  // carga: 'cargando' | 'listo' | 'no-existe' | 'error' (solo en edición)
  const [carga, setCarga] = useState(edicion ? 'cargando' : 'listo')
  const [intento, setIntento] = useState(0)
  // Lo que había al abrir la edición: solo se enviará lo que sea distinto
  const [original, setOriginal] = useState(null)
  const [datos, setDatos] = useState(DATOS_VACIOS)
  const [errores, setErrores] = useState({})
  const [errorGeneral, setErrorGeneral] = useState(null)
  const [guardando, setGuardando] = useState(false)
  // Otro material con el mismo nombre, mientras se pregunta si seguir
  const [repetido, setRepetido] = useState(null)
  // Nombre repetido que ya se ha aceptado: al reintentar no se vuelve a
  // preguntar
  const [nombreAceptado, setNombreAceptado] = useState(null)

  const idUbicaciones = useId()
  const ubicaciones = useMemo(() => ubicacionesDe(materiales), [materiales])

  // Elementos a los que se puede llevar el foco, por campo
  const campos = useRef({})
  const refCampo = (nombre) => (elemento) => {
    campos.current[nombre] = elemento
  }
  const enfocarError = useRef(false)

  // La lista y las opciones: para las categorías, los estados, las ubicaciones
  // ya usadas y los nombres repetidos
  useEffect(() => {
    recargar()
  }, [recargar])

  // Edición: carga los datos actuales, no los de la lista, que pueden ser de
  // hace un rato
  useEffect(() => {
    if (!edicion) return
    let cancelada = false

    obtenerMaterial(id)
      .then((material) => {
        if (cancelada) return
        const guardados = camposDeMaterial(material)
        setOriginal({
          campos: guardados,
          ultimoCambio: material.ultimo_cambio_el,
        })
        setDatos(datosDesdeCampos(guardados))
        setCarga('listo')
      })
      .catch((error) => {
        if (cancelada) return
        const noExiste = error instanceof ErrorApi && error.estado === 404
        setCarga(noExiste ? 'no-existe' : 'error')
      })

    return () => {
      cancelada = true
    }
  }, [edicion, id, intento])

  // Tras pintar los errores, el foco va al primer campo con error (así el
  // lector de pantalla lee también su mensaje)
  useEffect(() => {
    if (!enfocarError.current) return
    enfocarError.current = false
    const primero = ORDEN_CAMPOS.find((campo) => errores[campo])
    campos.current[primero]?.focus()
  }, [errores])

  // Cambia un dato y quita los errores que dependían de él
  function cambiar(cambios, ...conError) {
    setDatos((actuales) => ({ ...actuales, ...cambios }))
    if (conError.some((campo) => errores[campo])) {
      setErrores((actuales) =>
        Object.fromEntries(
          Object.entries(actuales).filter(
            ([campo]) => !conError.includes(campo),
          ),
        ),
      )
    }
  }

  function mostrarErrores(nuevos) {
    enfocarError.current = true
    setErrores(nuevos)
  }

  function alEnviar(evento) {
    evento.preventDefault()
    if (guardando) return
    setErrorGeneral(null)

    const locales = validarDatos(datos)
    if (Object.keys(locales).length > 0) {
      mostrarErrores(locales)
      return
    }
    setErrores({})

    // Solo se pregunta en un alta o si se ha cambiado el nombre
    const nombre = sinEspacios(datos.nombre)
    const otro =
      nombre !== original?.campos.nombre && nombre !== nombreAceptado
        ? buscarNombreRepetido(materiales, nombre, idMaterial)
        : null
    if (otro) setRepetido(otro)
    else enviar()
  }

  function aceptarNombre() {
    setNombreAceptado(sinEspacios(datos.nombre))
    setRepetido(null)
    enviar()
  }

  async function enviar() {
    setGuardando(true)

    try {
      const resultado = await guardar(camposDesdeDatos(datos), original)
      if (resultado) guardarEnMaterial(resultado.material)

      // replace: el botón atrás desde la ficha no vuelve al formulario.
      // sinAplicar: los campos que otra persona cambió después; lo avisa la
      // ficha, donde ya se ven los datos que valen
      navigate(`/almacen/material/${idMaterial}`, {
        replace: true,
        state: {
          ...estadoNavegacion,
          sinAplicar: resultado?.sinAplicar ?? [],
        },
      })
    } catch (error) {
      setGuardando(false)
      mostrarFallo(error)
    }
  }

  function mostrarFallo(error) {
    if (error.estado === 422) {
      // Cada mensaje, en su campo; los que no son de un campo del
      // formulario, en el aviso general
      const porCampo = Object.entries(erroresDesdeApi(error))
      const visibles = porCampo.filter(([c]) => ORDEN_CAMPOS.includes(c))
      const otros = porCampo.filter(([c]) => !ORDEN_CAMPOS.includes(c))

      if (otros.length > 0) setErrorGeneral(otros[0][1])
      else if (visibles.length === 0) setErrorGeneral(error.message)
      if (visibles.length > 0) mostrarErrores(Object.fromEntries(visibles))
      return
    }

    if (error.tipo === 'red') {
      setErrorGeneral(
        'No se puede conectar con el servidor. Lo escrito sigue aquí: vuelve a intentarlo.',
      )
      return
    }

    // 409: no se pudo renombrar la carpeta de las fotos; el servidor lo explica
    setErrorGeneral(
      error.estado === 409
        ? error.message
        : 'No se ha podido guardar. Vuelve a intentarlo.',
    )
  }

  function reintentarCarga() {
    recargar()
    if (carga === 'error') {
      setCarga('cargando')
      setIntento((n) => n + 1)
    }
  }

  const cabecera = (
    <CabeceraPantalla
      titulo={edicion ? 'Editar material' : 'Nuevo material'}
      volverA={volverA}
      textoVolver={edicion ? 'Ficha' : 'Almacén'}
      estadoVolver={estadoNavegacion}
    />
  )

  if (carga === 'no-existe') {
    return (
      <>
        {cabecera}
        <Aviso variante="error" titulo="Este material no existe" />
        <Boton variante="secundario" to="/almacen" bloque>
          Ir al Almacén
        </Boton>
      </>
    )
  }

  // Al reintentar, las opciones siguen en "error" hasta que llegan; que la
  // lista se esté cargando dice que ya se han vuelto a pedir
  const reintentando = estadoOpciones === 'error' && estadoLista === 'cargando'
  const estado = juntarEstados(
    carga,
    reintentando ? 'cargando' : estadoOpciones,
  )

  if (estado === 'cargando') {
    return (
      <>
        {cabecera}
        <p role="status" className="formulario-material__aviso">
          Cargando los datos…
        </p>
      </>
    )
  }

  if (estado === 'error') {
    return (
      <>
        {cabecera}
        <Aviso variante="error" titulo="No se pueden cargar los datos">
          Comprueba que estás en la wifi de casa y que el servidor está
          encendido.
        </Aviso>
        <Boton
          variante="secundario"
          icono={RefreshCw}
          bloque
          onClick={reintentarCarga}
        >
          Reintentar
        </Boton>
      </>
    )
  }

  return (
    <>
      {cabecera}

      {/* noValidate: los errores los muestra la app, no el navegador */}
      <form className="formulario-material" onSubmit={alEnviar} noValidate>
        <CampoTexto
          ref={refCampo('nombre')}
          etiqueta="Nombre (obligatorio)"
          maxLength={80}
          autoComplete="off"
          value={datos.nombre}
          onChange={(e) => cambiar({ nombre: e.target.value }, 'nombre')}
          error={errores.nombre}
        />

        <CampoSeleccion
          ref={refCampo('categoria')}
          etiqueta="Categoría (obligatorio)"
          opciones={[
            { valor: '', texto: 'Elige…', desactivada: true },
            ...opciones.categorias,
          ]}
          value={datos.categoria}
          onChange={(e) => cambiar({ categoria: e.target.value }, 'categoria')}
          error={errores.categoria}
        />

        <CampoNumero
          ref={refCampo('cantidad')}
          etiqueta="Cantidad (obligatorio)"
          minimo={1}
          valor={datos.cantidad}
          // Con el total escrito, el precio también depende de la cantidad
          alCambiar={(cantidad) =>
            cambiar({ cantidad }, 'cantidad', 'precio_unitario')
          }
          error={errores.cantidad}
        />

        <CampoTexto
          ref={refCampo('ubicacion')}
          etiqueta="Ubicación"
          ayuda="Opcional. Elige una de las que ya usas o escribe otra."
          maxLength={80}
          autoComplete="off"
          list={idUbicaciones}
          value={datos.ubicacion}
          onChange={(e) => cambiar({ ubicacion: e.target.value }, 'ubicacion')}
          error={errores.ubicacion}
        />
        {/* Sugerencias del propio navegador: las enseña al escribir */}
        <datalist id={idUbicaciones}>
          {ubicaciones.map((ubicacion) => (
            <option key={ubicacion} value={ubicacion} />
          ))}
        </datalist>

        <GrupoOpciones
          ref={refCampo('estado')}
          leyenda="Estado (obligatorio)"
          opciones={opciones.estados}
          valor={datos.estado}
          alCambiar={(valor) => cambiar({ estado: valor }, 'estado')}
          error={errores.estado}
        />

        <CampoFechaPrecision
          leyenda="Fecha de compra (opcional)"
          valor={datos.compra}
          alCambiar={(cambios) =>
            cambiar(
              { compra: { ...datos.compra, ...cambios } },
              'fecha_compra',
              'precision_compra',
            )
          }
          etiquetas={ETIQUETAS_COMPRA}
          error={errores.fecha_compra}
          errorPrecision={errores.precision_compra}
          refPrecision={refCampo('precision_compra')}
          refFecha={refCampo('fecha_compra')}
        />

        <CampoPrecio
          ref={refCampo('precio_unitario')}
          valor={datos.precio}
          cantidad={datos.cantidad}
          alCambiar={(precio) => cambiar({ precio }, 'precio_unitario')}
          error={errores.precio_unitario}
        />

        <AreaTexto
          ref={refCampo('notas')}
          etiqueta="Notas"
          ayuda="Opcional."
          maxLength={2000}
          value={datos.notas}
          onChange={(e) => cambiar({ notas: e.target.value }, 'notas')}
          error={errores.notas}
        />

        {errorGeneral && (
          <Aviso variante="error" titulo="No se ha guardado">
            {errorGeneral}
          </Aviso>
        )}

        <div className="formulario-material__acciones">
          <Boton type="submit" icono={Save} bloque disabled={guardando}>
            {guardando ? 'Guardando…' : 'Guardar'}
          </Boton>
          <Boton
            variante="secundario"
            to={volverA}
            state={estadoNavegacion}
            bloque
          >
            Cancelar
          </Boton>
        </div>
      </form>

      <DialogoConfirmar
        abierto={repetido !== null}
        titulo="Ya hay un material con ese nombre"
        textoAccion="Guardar igualmente"
        alConfirmar={aceptarNombre}
        alCancelar={() => setRepetido(null)}
      >
        {repetido?.archivado
          ? `«${repetido.nombre}» está archivado: si es el mismo, puedes reactivarlo desde su ficha.`
          : `«${repetido?.nombre}» ya está en el inventario. Si es el mismo, cancela y cambia su cantidad.`}
      </DialogoConfirmar>
    </>
  )
}

export default FormularioMaterial
