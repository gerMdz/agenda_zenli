export const admiteClavesAcceso = window.isSecureContext
  && typeof window.PublicKeyCredential?.parseCreationOptionsFromJSON === 'function'
  && typeof window.PublicKeyCredential?.parseRequestOptionsFromJSON === 'function'

export async function usarClaveAcceso(opciones, crear = false) {
  const publicKey = crear
    ? PublicKeyCredential.parseCreationOptionsFromJSON(opciones)
    : PublicKeyCredential.parseRequestOptionsFromJSON(opciones)
  try {
    const credencial = crear
      ? await navigator.credentials.create({ publicKey })
      : await navigator.credentials.get({ publicKey })
    if (!credencial) throw new Error('No se obtuvo una clave de acceso.')
    return credencial.toJSON()
  } catch (fallo) {
    if (fallo.name === 'NotAllowedError') {
      throw new Error(
        crear
          ? 'El registro se canceló o no se pudo completar el desbloqueo. Podés volver a intentar.'
          : 'El desbloqueo se canceló o este dispositivo todavía no tiene una clave registrada. Si es la primera vez en este equipo, ingresá con tu correo y contraseña y activala desde Menú de cuenta → Huella o PIN del dispositivo.',
      )
    }
    if (fallo.name === 'InvalidStateError') {
      throw new Error('Ya hay una clave de esta cuenta guardada en el autenticador.')
    }
    throw fallo
  }
}
