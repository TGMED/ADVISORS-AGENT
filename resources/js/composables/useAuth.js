import {computed, ref} from "vue"
import {useRouter} from "vue-router"
import {authAPI} from "../services/api"

const user = ref(null)
const token = ref(null)
const loading = ref(false)
const error = ref(null)

export function useAuth() {
    const router = useRouter()

    const isAuthenticated = computed(() => !!token.value && !!user.value)

    const userRole = computed(() => {
        return user.value?.role_name?.toLowerCase() || user.value?.role?.toLowerCase() || null
    })

    const hasRole = (role) => {
        return userRole.value === role.toLowerCase()
    }

    const hasAnyRole = (roles) => {
        return roles.some((role) => hasRole(role))
    }

    const isAgent = computed(() => hasRole("agent"))
    const isCounselor = computed(() => hasRole("counselor"))

    const initAuth = () => {
        const savedToken = localStorage.getItem("auth_token")
        const savedUser = localStorage.getItem("user")

        if (savedToken && savedUser) {
            token.value = savedToken
            try {
                user.value = JSON.parse(savedUser)
            } catch (e) {
                localStorage.removeItem("auth_token")
                localStorage.removeItem("user")
                token.value = null
                user.value = null
            }
        }
    }

    const clearError = () => {
        error.value = null
    }

    const login = async (credentials) => {
        loading.value = true
        error.value = null

        try {
            const response = await authAPI.login(credentials)
            const {token: authToken, user: userData} = response.data.data

            if (!authToken || !userData) {
                throw new Error("Invalid response from server")
            }

            token.value = authToken
            user.value = userData

            localStorage.setItem("auth_token", authToken)
            localStorage.setItem("user", JSON.stringify(userData))

            await router.push("/dashboard")
            return {success: true}
        } catch (err) {
            const data = err.response?.data
            // Login validation errors arrive as {error: {field: [messages]}}; flatten them to text
            const validationErrors = data?.error && typeof data.error === "object"
                ? Object.values(data.error).flat().join(" ")
                : data?.error
            const errorMessage = validationErrors || data?.message || "Login failed. Please check your credentials."
            error.value = errorMessage
            return {success: false, error: errorMessage}
        } finally {
            loading.value = false
        }
    }

    const register = async (userData) => {
        loading.value = true
        error.value = null

        try {
            const {data} = await authAPI.register(userData)
            const {user: newUser, message} = data

            if (!newUser) {
                throw new Error("Invalid response from server")
            }

            user.value = newUser
            localStorage.setItem("user", JSON.stringify(newUser))

            await router.push("/login")

            return {success: true, message}
        } catch (err) {
            const errorMessage = err.response?.message || err.response?.data?.message || err.message || "Registration failed"

            error.value = errorMessage
            user.value = null
            localStorage.removeItem("user")

            return {success: false, error: errorMessage}
        } finally {
            loading.value = false
        }
    }

    const logout = async () => {
        try {
            await authAPI.logout()
        } catch (err) {
            console.error("Logout error:", err)
        } finally {
            token.value = null
            user.value = null
            localStorage.removeItem("auth_token")
            localStorage.removeItem("user")
            router.push("/login")
        }
    }

    const fetchUser = async () => {
        try {
            const response = await authAPI.getUser()
            user.value = response.data.user
            localStorage.setItem("user", JSON.stringify(response.data.user))
        } catch (err) {
            console.error("Fetch user error:", err)
            token.value = null
            user.value = null
            localStorage.removeItem("auth_token")
            localStorage.removeItem("user")
        }
    }

    return {
        user,
        token,
        loading,
        error,
        isAuthenticated,
        userRole,
        isAgent,
        isCounselor,
        hasRole,
        hasAnyRole,
        initAuth,
        login,
        register,
        logout,
        fetchUser,
        clearError, // Export clearError function
    }
}
