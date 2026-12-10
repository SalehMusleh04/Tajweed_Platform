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

export async function getPublicAccount(signal) {
    const { data } = await axiosClient.get('/api/account/me', { ...config, signal })
    return data.data
}

export async function getChildren(signal) {
    const { data } = await axiosClient.get('/api/account/children', { ...config, signal })
    return data.data
}

export async function createChild(payload) {
    const { data } = await axiosClient.post('/api/account/children', payload, config)
    return data.data
}

export function submitQualifications(qualifications) {
    return axiosClient.post('/api/account/qualifications', { qualifications }, config)
}

export function logoutPublic() {
    return endSession('/api/account/logout')
}
