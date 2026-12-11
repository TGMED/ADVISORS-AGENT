import axios from "axios"

const api = axios.create({
    baseURL: "/api", headers: {
        "Content-Type": "application/json", Accept: "application/json", "X-Requested-With": "XMLHttpRequest",
    },
})

api.interceptors.request.use((config) => {
    const token = localStorage.getItem("auth_token")
    if (token) {
        config.headers.Authorization = `Bearer ${token}`
    }
    return config
}, (error) => {
    return Promise.reject(error)
},)

api.interceptors.response.use((response) => response, (error) => {
    // A 401 from login/register/OTP means bad credentials, not an expired session:
    // let the page show the error instead of reloading /login and wiping it.
    const isAuthRequest = error.config?.url?.startsWith("/auth/")
    if (error.response?.status === 401 && !isAuthRequest) {
        localStorage.removeItem("auth_token")
        localStorage.removeItem("user")
        window.location.href = "/login"
    }
    return Promise.reject(error)
},)

/**
 * Turn an Axios error into a list of human-readable messages.
 * fileNames maps "documents.N.*" / "application_documents.N" validation keys back to the attached file name.
 */
export const getApiErrorMessages = (err, {fallback = 'Request failed', fileNames = []} = {}) => {
    const response = err?.response
    const data = response?.data
    const serverMessage = typeof data === 'object' ? (data?.message || data?.error?.message) : null

    if (!response) {
        if (err?.code === 'ECONNABORTED') {
            return ['The request timed out. Large files can take a while, please try again.']
        }
        return ['Could not reach the server. Check your internet connection and try again.']
    }

    if (response.status === 413) {
        return [serverMessage || 'The attached files are too large for the server to accept. Try fewer or smaller files.']
    }

    if (response.status === 422 && data?.errors) {
        return Object.entries(data.errors).flatMap(([field, messages]) => {
            const match = field.match(/^(?:application_documents\.(\d+)|documents\.(\d+)\.\w+)$/)
            const index = match ? Number(match[1] ?? match[2]) : null
            const prefix = match ? `${fileNames[index] || `File ${index + 1}`}: ` : ''
            return messages.map(message => prefix + message)
        })
    }

    if (response.status >= 500) {
        return [serverMessage && serverMessage !== 'Server Error'
            ? `Server error (${response.status}): ${serverMessage}`
            : `Server error (${response.status}). Please try again or contact support.`]
    }

    return [serverMessage || `${fallback} (status ${response.status})`]
}

/** Append [{file, type, label}] as documents[i][file|type|label], the shape the API validates. */
const appendDocuments = (formData, documents = []) => {
    documents.forEach(({file, type, label}, index) => {
        formData.append(`documents[${index}][file]`, file)
        formData.append(`documents[${index}][type]`, type)
        if (label) formData.append(`documents[${index}][label]`, label)
    })
}

const isCounselor = () => {
    const userStr = localStorage.getItem('user')
    if (!userStr) return false
    try {
        const user = JSON.parse(userStr)
        const role = user.role_name?.toLowerCase() || user.role?.toLowerCase()
        return role === 'counselor'
    } catch (e) {
        return false
    }
}

export const authAPI = {
    login: (credentials) => api.post("/auth/login", credentials),
    register: (userData) => api.post("/auth/register", userData),
    logout: () => api.post("/auth/logout"),
    getUser: () => api.get("/user"),
    getOtp: (data) => api.post("/auth/otp", data),
    resetPassword: (data) => api.post("/auth/reset-password", data),
    verifyOtp: (email, token, destination) => api.post("/auth/verify-otp", {email, token, destination}),
    getBDMOfficers: () => api.get("/bdm-officers"),
}

export const dashboardAPI = {
    // Agent endpoints (regular)
    getStats: () => api.get('/dashboard/stats'),
    getApplicationsTrend: () => api.get('/dashboard/applications-trend'),
    getApplicationsStatus: () => api.get('/dashboard/applications-status'),
    getMonthlyApplications: () => api.get('/dashboard/monthly-applications'),
    getRecentActivity: () => api.get('/dashboard/recent-activity'),

    // Counselor endpoints
    getCounselorStats: () => api.get('/admin/dashboard/stats'),
    getCounselorApplicationsTrend: () => api.get('/admin/dashboard/applications-trend'),
    getCounselorApplicationsStatus: () => api.get('/admin/dashboard/applications-status'),
    getCounselorMonthlyApplications: () => api.get('/admin/dashboard/monthly-applications'),
    getCounselorRecentActivity: () => api.get('/admin/dashboard/recent-activity'),
    getCounselorMonthlyAgentApplications: () => api.get('/admin/dashboard/monthly-agent-registration'),
}

export const applicationsAPI = {
    getAll: (page, perPage, search = '', start_date = '', end_date = '') => api.get('/applications', {params: {page, per_page: perPage, ...(search && {search}), ...(start_date && {start_date}), ...(end_date && {end_date})}}),
    getOne: (id) => api.get(`/applications/${id}`),
    getStatus: () => api.get(`/application-status`),
    create: (data) => {
        const formData = new FormData()

        Object.keys(data).forEach((key) => {
            if (key === "documents") return
            if (Array.isArray(data[key])) {
                data[key].forEach((item, index) => {
                    formData.append(`${key}[${index}]`, item)
                })
            } else {
                formData.append(key, data[key])
            }
        })

        appendDocuments(formData, data.documents)

        return api.post("/applications", formData, {
            headers: {
                "Content-Type": "multipart/form-data",
            },
        })
    },
    update: (id, data) => {
        const formData = new FormData()

        Object.keys(data).forEach((key) => {
            if (key !== "application_documents") {
                if (Array.isArray(data[key])) {
                    data[key].forEach((item, index) => {
                        formData.append(`${key}[${index}]`, item)
                    })
                } else {
                    formData.append(key, data[key])
                }
            }
        })

        if (data.application_documents && data.application_documents.length > 0) {
            data.application_documents.forEach((file, index) => {
                formData.append(`application_documents[${index}]`, file)
            })
        }

        return api.put(`/applications/${id}`, formData, {
            headers: {
                "Content-Type": "multipart/form-data",
            },
        })
    },
    patch: (id, data) => {
        const formData = new FormData()

        Object.keys(data).forEach((key) => {
            if (key !== "application_documents") {
                if (Array.isArray(data[key])) {
                    data[key].forEach((item, index) => {
                        formData.append(`${key}[${index}]`, item)
                    })
                } else {
                    formData.append(key, data[key])
                }
            }
        })

        if (data.application_documents && data.application_documents.length > 0) {
            data.application_documents.forEach((file, index) => {
                formData.append(`application_documents[${index}]`, file)
            })
        }

        return api.patch(`/applications/${id}`, formData, {
            headers: {
                "Content-Type": "multipart/form-data",
            },
        })
    },
    delete: (id) => api.delete(`/applications/${id}`),

    // Counselor endpoints
    getCounselorApplications: (page, perPage, search = '', start_date = '', end_date = '') => api.get('/admin/applications', {
        params: {
            page,
            per_page: perPage,
            ...(search && {search}),
            ...(start_date && {start_date}),
            ...(end_date && {end_date})
        }
    }),
    getCounselorApplicationById: (id) => api.get(`/admin/applications/${id}`),
    updateCounselorApplicationStatus: (id, data) => api.patch(`/admin/applications/${id}`, data),

}

export const studentsAPI = {
    // Agent endpoints (regular)
    getAll: (page, perPage, search = '', start_date = '', end_date = '') => api.get('/students', {params: {page, per_page: perPage, ...(search && {search}), ...(start_date && {start_date}), ...(end_date && {end_date})}}),
    getById: (id) => api.get(`/students/${id}`),
    create: (studentData) => api.post('/students', studentData),
    update: (id, studentData) => api.put(`/students/${id}`, studentData),
    delete: (id) => api.delete(`/students/${id}`),
    search: (query) => api.get(`/students/search?q=${query}`),
    validateStudent: (email) => api.post("/students/validate", {email}),

    // Counselor endpoints (assigned students only)
    getCounselorStudents: (page, perPage, search = '', start_date = '', end_date = '') => api.get('/admin/students', {params: {page, per_page: perPage, ...(search && {search}), ...(start_date && {start_date}), ...(end_date && {end_date})}}),
    getCounselorStudentById: (id) => api.get(`/admin/students/${id}`),
    updateCounselorStudent: (id, studentData) => api.put(`/admin/students/${id}`, studentData),
    searchCounselorStudents: (query) => api.get(`/admin/students/search?q=${query}`),
}

export const documentsAPI = {
    requirements: () => api.get("/document-requirements"),
    list: (applicationId) => api.get(`/applications/${applicationId}/documents`),
    upload: (applicationId, documents) => {
        const formData = new FormData()
        appendDocuments(formData, documents)
        return api.post(`/applications/${applicationId}/documents`, formData, {headers: {"Content-Type": "multipart/form-data"}})
    },
    update: (documentId, data) => api.patch(`/documents/${documentId}`, data),
    replace: (documentId, file) => {
        const formData = new FormData()
        formData.append("file", file)
        return api.post(`/documents/${documentId}/replace`, formData, {headers: {"Content-Type": "multipart/form-data"}})
    },
    remove: (documentId) => api.delete(`/documents/${documentId}`),
    // Files come back as Blobs: the API needs the auth header, which a plain <a href> or <iframe src> cannot send
    file: (documentId, {download = false} = {}) => api.get(`/documents/${documentId}/file`, {
        params: download ? {download: 1} : {},
        responseType: "blob",
    }),
    downloadAll: (applicationId) => api.get(`/applications/${applicationId}/documents/download`, {responseType: "blob"}),
}

// Counselors: the document checklist (document types, study levels, what each level requires)
export const checklistAPI = {
    get: () => api.get("/admin/document-checklist"),
    addType: (data) => api.post("/admin/document-types", data),
    updateType: (id, data) => api.patch(`/admin/document-types/${id}`, data),
    addLevel: (data) => api.post("/admin/study-levels", data),
    updateLevel: (id, data) => api.patch(`/admin/study-levels/${id}`, data),
}

export const bdmOfficersAPI = {
    getAll: () => api.get("/bdm-officers"), getOne: (id) => api.get(`/bdm-officers/${id}`),
}

export const coursesAPI = {
    getAll: () => api.get("/courses"),
    search: (searchTerm = "", perPage = 10) => api.get("/courses", {params: {search: searchTerm, per_page: perPage}}),
    getOne: (id) => api.get(`/courses/${id}`),
}

export const schoolsAPI = {
    getAll: () => api.get("/schools"),
    search: (searchTerm = "", perPage = 10) => api.get("/schools", {params: {search: searchTerm, per_page: perPage}}),
    getOne: (id) => api.get(`/schools/${id}`),
}

export const countriesAPI = {
    getAll: () => api.get("/countries"),
    search: (searchTerm = "", perPage = 10) => api.get("/countries", {params: {search: searchTerm, per_page: perPage}}),
    getOne: (id) => api.get(`/countries/${id}`),
}

export const agentsAPI = {
    getAll: (page, per_page, term, start_date = '', end_date = '') => api.get('/admin/agents', {
        params: {
            page,
            per_page,
            ...(term && {term}),
            ...(start_date && {start_date}),
            ...(end_date && {end_date})
        }
    })
}

export default api
