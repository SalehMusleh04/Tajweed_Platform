export const teacherReviewChannel = 'teacher-review-updates'

export function announceTeacherReviewChange() {
    if (typeof BroadcastChannel !== 'function') return
    const channel = new BroadcastChannel(teacherReviewChannel)
    channel.postMessage(null)
    channel.close()
}
