import useRequest from '../../shared/api/useRequest'
import api from '../../shared/api/axiosClient'

let status
function loadStatus() {
    status ??= api.get('/api/messaging-status', { skipSessionCheck: true })
        .then(response => response.data.enabled === true)
        .catch(error => {
            status = null
            throw error
        })
    return status
}

export default function useMessagingEnabled() {
    return useRequest(loadStatus, 'messaging-status').data === true
}
