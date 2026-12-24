window.postGameRequest = async (url, csrf, data = {}) => {
    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            headers: {'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},
            body: JSON.stringify(data),
        });
    } catch {
        throw new Error('No pudimos conectar con SoloDiscos. Vuelve a intentar.');
    }

    if (response.status === 401 || response.status === 419) {
        throw new Error('Tu sesión venció. Recarga la página e inicia sesión si es necesario.');
    }
    if (response.status === 429) {
        throw new Error('Hay demasiadas solicitudes. Espera un momento y vuelve a intentar.');
    }
    if (response.status >= 500) {
        throw new Error('El servidor no pudo continuar la partida. Vuelve a intentar (HTTP ' + response.status + ').');
    }

    const result = await response.json().catch(() => null);
    if (!result || typeof result !== 'object' || Array.isArray(result)) {
        throw new Error('Recibimos una respuesta inesperada del servidor. Vuelve a intentar (HTTP ' + response.status + ').');
    }
    if (!response.ok) throw new Error(result.message || 'No pudimos continuar la partida.');
    return result;
};
