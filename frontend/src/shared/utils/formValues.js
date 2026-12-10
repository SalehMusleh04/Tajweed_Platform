export function readFormValues(form) {
    return Object.fromEntries(Array.from(new FormData(form), ([key, value]) => [
        key,
        typeof value === 'string' && !['password', 'password_confirmation', 'current_password'].includes(key)
            ? value.trim()
            : value,
    ]))
}
