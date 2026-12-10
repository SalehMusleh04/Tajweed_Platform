import axios from 'axios'

const axiosClient = axios.create({
    baseURL: import.meta.env.VITE_API_URL,
    withCredentials: true,
    withXSRFToken: true,
    headers: { Accept: 'application/json' },
})

axiosClient.interceptors.response.use(undefined, (error) => {
    const status = error.response?.status
    if ([401, 403, 419].includes(status) && !error.config?.skipSessionCheck) {
        window.dispatchEvent(new CustomEvent('admin-session-invalid', { detail: status }))
    }
    return Promise.reject(error)
})

export default axiosClient
