import useRequest from '../../../shared/api/useRequest'
import { getDashboard } from '../api/dashboardApi'

export { useRequest }

export default function useDashboard() {
    return useRequest(getDashboard)
}
