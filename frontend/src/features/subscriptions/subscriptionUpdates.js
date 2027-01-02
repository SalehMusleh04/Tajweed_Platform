export const subscriptionBalanceChannel = 'tajweed-subscription-balance'

export function announceSubscriptionBalanceUpdate() {
    if (typeof BroadcastChannel !== 'function') return
    const channel = new BroadcastChannel(subscriptionBalanceChannel)
    channel.postMessage('refresh')
    channel.close()
}
