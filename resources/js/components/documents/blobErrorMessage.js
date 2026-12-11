import {getApiErrorMessages} from '../../services/api'

/**
 * Requests made with responseType "blob" get their JSON error bodies back as a Blob too.
 * Read it as JSON so the server's message (e.g. "This file is missing on the server") reaches the user.
 */
export const blobErrorMessage = async (err, fallback) => {
    const data = err?.response?.data
    if (data instanceof Blob) {
        try {
            err.response.data = JSON.parse(await data.text())
        } catch {
            err.response.data = null
        }
    }
    return getApiErrorMessages(err, {fallback}).join(' ')
}
