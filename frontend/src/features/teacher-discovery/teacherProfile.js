import client from '../../shared/api/axiosClient'

export const endpoint = '/api/teacher-discovery'
const action = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-forest px-3 py-2 text-center text-sm font-bold disabled:opacity-50'
export const button = action + ' text-forest hover:bg-soft-surface'
export const primary = action + ' bg-forest text-white hover:bg-forest-hover hover:text-white'
export const panel = 'rounded-card border border-line bg-surface p-4 shadow-sm sm:p-5'
export const levels = ['تأسيسي', 'تكميلي', 'متقدم']

export async function loadProfileData(signal, path) {
    if (!path) return null
    return (await client.get(endpoint + path, { signal })).data
}

export function addDays(date, days) {
    return new Date(Date.parse(date) + days * 86400000).toISOString().slice(0, 10)
}

