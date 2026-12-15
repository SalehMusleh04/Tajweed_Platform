import axiosClient from '../../shared/api/axiosClient'

export const sessionOptions = { skipSessionCheck: true }

export async function loadProgress(signal, url) {
    if (!url) return null
    const { data } = await axiosClient.get(url, { ...sessionOptions, signal })
    return data
}

export const understanding = { needs_practice: 'يحتاج إلى تدريب', good: 'جيد', excellent: 'ممتاز' }
export const mastery = { in_progress: 'قيد التعلّم', mastered: 'متقن' }
