import axiosClient from '../../../shared/api/axiosClient'

const config = { skipSessionCheck: true }

export async function getAdmin(signal) {
    const { data } = await axiosClient.get('/api/admin/me', { ...config, signal })
    return data
}

export function logout() {
    return endSession('/api/admin/logout')
}

async function endSession(path) {
    try {
        await axiosClient.post(path, {}, config)
    } catch (error) {
        if (error.response?.status !== 419) throw error
        await axiosClient.get('/sanctum/csrf-cookie', config)
        await axiosClient.post(path, {}, config)
    }
}

async function startAccountRequest(action, data) {
    await axiosClient.get('/sanctum/csrf-cookie', config)
    const response = await axiosClient.post(`/api/account/${action}`, data, config)
    return response.data.data
}

export function register(data) {
    return startAccountRequest('register', data)
}

export function login(credentials) {
    return startAccountRequest('login', credentials)
}

export async function loginAdmin(credentials) {
    await axiosClient.get('/sanctum/csrf-cookie', config)
    const { data } = await axiosClient.post('/api/admin/login', credentials, config)
    return data.user
}

export function requestPasswordReset(data) {
    return startAccountRequest('forgot-password', data)
}

export function resetPassword(data) {
    return startAccountRequest('reset-password', data)
}

export function resendVerification(locale) {
    return startAccountRequest('email/resend', { locale })
}

export async function getPublicAccount(signal) {
    const { data } = await axiosClient.get('/api/account/me', { ...config, signal })
    return data.data
}

export async function getWebsiteAccount(signal) {
    try {
        return await getPublicAccount(signal)
    } catch (error) {
        if (error.response?.status === 401) return null
        throw error
    }
}

export function submitQualifications(qualifications) {
    return axiosClient.post('/api/account/qualifications', { qualifications }, config)
}

export function logoutPublic() {
    return endSession('/api/account/logout')
}

export const accountSessionChannel = 'tajweed-account-session'

export function announceAccountSessionChange() {
    if (typeof BroadcastChannel !== 'function') return
    const channel = new BroadcastChannel(accountSessionChannel)
    channel.postMessage('refresh')
    channel.close()
}
