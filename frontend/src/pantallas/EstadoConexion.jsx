import { useEffect, useState } from 'react'
import { RefreshCw } from 'lucide-react'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import { consultarEstado } from '../api/estado.js'

// Texto y variante de Aviso de cada estado
const MENSAJES = {
  comprobando: {
    variante: 'info',
    titulo: 'Comprobando la conexión…',
    detalle: 'Consultando el servidor.',
  },
  ok: {
    variante: 'correcto',
    titulo: 'Conexión correcta',
    detalle: 'La API y la base de datos funcionan.',
  },
  'sin-api': {
    variante: 'error',
    titulo: 'No se puede conectar con la API',
    detalle: 'Comprueba que el servidor de Laravel está arrancado.',
  },
  'sin-base-datos': {
    variante: 'error',
    titulo: 'La base de datos no responde',
    detalle: 'La API funciona, pero no llega a la base de datos.',
  },
}

function EstadoConexion() {
  const [estado, setEstado] = useState('comprobando')
  const [intento, setIntento] = useState(0)

  // Se ejecuta al abrir la página y cada vez que cambia "intento"
  useEffect(() => {
    const controlador = new AbortController()

    consultarEstado(controlador.signal).then((nuevoEstado) => {
      // Si la petición se canceló, su resultado ya no interesa
      if (!controlador.signal.aborted) setEstado(nuevoEstado)
    })

    return () => controlador.abort()
  }, [intento])

  function volverAComprobar() {
    setEstado('comprobando')
    setIntento((n) => n + 1)
  }

  const mensaje = MENSAJES[estado]

  return (
    <>
      <CabeceraPantalla
        titulo="Estado de la conexión"
        volverA="/mas"
        textoVolver="Más"
      />

      {/* El mismo Aviso cambia de contenido: el lector de pantalla lo anuncia */}
      <Aviso variante={mensaje.variante} titulo={mensaje.titulo}>
        {mensaje.detalle}
      </Aviso>

      <Boton
        variante="secundario"
        icono={RefreshCw}
        bloque
        onClick={volverAComprobar}
        disabled={estado === 'comprobando'}
      >
        Volver a comprobar
      </Boton>
    </>
  )
}

export default EstadoConexion
