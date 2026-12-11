// Shared rules and helpers for application documents (mirror the server's validation).

export const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']
export const ACCEPT_ATTRIBUTE = ALLOWED_EXTENSIONS.map(ext => `.${ext}`).join(',')
export const MAX_FILE_SIZE = 10 * 1024 * 1024

/** Returns an error message for a file the server would reject, or null if it is fine. */
export const validateDocumentFile = (file) => {
    const extension = file.name.split('.').pop().toLowerCase()
    if (!ALLOWED_EXTENSIONS.includes(extension)) {
        return `${file.name}: .${extension} files are not allowed. Use ${ALLOWED_EXTENSIONS.join(', ')}.`
    }
    if (file.size > MAX_FILE_SIZE) {
        return `${file.name}: the file is ${(file.size / 1024 / 1024).toFixed(1)}MB, the maximum is 10MB.`
    }
    return null
}

// Checked in order: the first pattern that matches the file name wins.
const TYPE_HINTS = [
    ['waec', /\b(waec|neco|ssce|gce|o ?level)\b/],
    ['cas', /\b(cas|confirmation of acceptance)\b/],
    ['english_test', /\b(ielts|toefl|pte|duolingo|english test|english waiver)\b/],
    ['passport', /\b(passport|data page|bio ?data)\b/],
    ['cv', /\b(cv|resume|curriculum vitae)\b/],
    ['research_proposal', /\b(research proposal|proposal)\b/],
    ['reference_letter', /\b(references?|recommendation|referee)\b/],
    ['personal_statement', /\b(personal statement|statement of purpose|sop)\b/],
    ['degree_certificate', /\b(degree certificate|certificate|diploma)\b/],
    ['transcript', /\b(transcripts?|academic record)\b/],
]

/** Best guess of the document type from a file name ("John CV final.pdf" -> "cv"). The agent can change it. */
export const guessDocumentType = (fileName) => {
    const words = fileName.replace(/\.[^.]+$/, '').toLowerCase().replace(/[_\-.]+/g, ' ')
    return TYPE_HINTS.find(([, pattern]) => pattern.test(words))?.[0] || 'other'
}

export const formatBytes = (bytes) => {
    if (!bytes) return '0 KB'
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`
    return `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

/** Offer a fetched Blob to the user as a file download. */
export const saveBlob = (blob, fileName) => {
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = fileName
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
}

/** The file name from a Content-Disposition header, or the fallback. */
export const fileNameFromResponse = (response, fallback) => {
    const header = response.headers?.['content-disposition'] || ''
    const encoded = header.match(/filename\*=(?:UTF-8'')?([^;]+)/i)
    if (encoded) return decodeURIComponent(encoded[1].replace(/"/g, ''))
    const plain = header.match(/filename="?([^";]+)"?/i)
    return plain ? plain[1] : fallback
}
