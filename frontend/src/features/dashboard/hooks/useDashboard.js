import useRequest from '../../../shared/api/useRequest'
import { teacherReviewChannel } from '../../../shared/api/teacherReviewUpdates'
import { getDashboard } from '../api/dashboardApi'

export { useRequest }

export default function useDashboard() {
    return useRequest(getDashboard, undefined, { channel: teacherReviewChannel })
}
