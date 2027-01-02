export const featureUnavailableMessage = 'هذه الخدمة غير متاحة ضمن الإصدار الحالي من المنصة.'

export const aiAssistantEnabled = import.meta.env.MODE === 'development'
    && import.meta.env.VITE_AI_ASSISTANT_ENABLED === 'true'

export function roleFeatureUnavailable(role) {
    return Boolean(role) && !['admin', 'student', 'teacher'].includes(role)
}
