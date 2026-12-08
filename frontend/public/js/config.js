/**
 * Endereço da API.
 * Frontend e backend são aplicações separadas (portas diferentes),
 * por isso o endereço completo é declarado em um lugar só.
 *
 * O host acompanha o da página: aberta em 127.0.0.1:8080, a API é
 * 127.0.0.1:8081. No Windows com WSL, "localhost" pode cair no IPv6 (::1)
 * de outro processo e travar; quem abre por 127.0.0.1 não fica preso.
 */
const host = globalThis.location?.hostname || 'localhost';

export const API_BASE_URL = `http://${host}:8081`;
