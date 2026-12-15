import axios from 'axios'

const axiosClient = axios.create({
    baseURL: import.meta.env.VITE_API_URL,
    withCredentials: true,
    withXSRFToken: true,
    headers: { Accept: 'application/json' },
})

axiosClient.interceptors.response.use(undefined, (error) => {
    const status = error.response?.status
    if ([401, 419].includes(status) && /^\/api\/(account|notifications)(\/|$)/.test(error.config?.url ?? '')) {
        window.dispatchEvent(new Event('account-session-expired'))
    }
    if ([401, 403, 419].includes(status) && !error.config?.skipSessionCheck) {
        const event = error.config?.url?.startsWith('/api/teacher/')
            ? 'teacher-session-invalid'
            : 'admin-session-invalid'
        window.dispatchEvent(new CustomEvent(event, { detail: status }))
    }
    return Promise.reject(error)
})

export default axiosClient
