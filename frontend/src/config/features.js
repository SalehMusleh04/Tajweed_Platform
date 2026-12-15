export const FEATURES = {
    parentExperience: false,
    childMode: false,
}

export const featureUnavailableMessage = 'هذه الخدمة غير متاحة ضمن الإصدار الحالي من المنصة.'

export function roleFeatureUnavailable(role) {
    return (role === 'parent' && !FEATURES.parentExperience) || (role === 'child' && !FEATURES.childMode)
}

export function adminResourceUnavailable(resource) {
    return resource === 'parent-verifications' && !FEATURES.parentExperience
}
