import axiosClient from './axiosClient'

export default async function downloadTeacherDocument(base, { kind, index, extension }) {
    const { data } = await axiosClient.get(`${base}/${kind}/${index}`, { responseType: 'blob' })
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = `${kind}-${index + 1}.${extension}`
    document.body.append(link)
    link.click()
    link.remove()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}
