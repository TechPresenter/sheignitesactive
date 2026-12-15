import { api } from './api'
import { loadScript } from './hooks'

/**
 * Open the gateway checkout for a payment session returned by POST /orders or /orders/{no}/pay.
 * Resolves { status: 'paid' | 'pending' | 'failed' | 'dismissed', order? }.
 */
export async function runPayment(orderNo, payment, { accent = '#ca2329', storeName = 'SHE IGNITES' } = {}) {
  if (!payment) return { status: 'paid' }

  if (payment.gateway === 'cashfree') {
    await loadScript('https://sdk.cashfree.com/js/v3/cashfree.js')
    if (!window.Cashfree) throw new Error('Could not load the payment window. Please try again.')
    const cf = window.Cashfree({ mode: payment.mode === 'production' ? 'production' : 'sandbox' })
    const result = await cf.checkout({ paymentSessionId: payment.payment_session_id, redirectTarget: '_modal' })
    // Whatever the modal reports, the server is the source of truth.
    try {
      const order = await api.post('/payments/cashfree/verify', { order_no: orderNo })
      return { status: order.payment_status === 'paid' ? 'paid' : order.payment_status === 'failed' ? 'failed' : (result && result.error ? 'dismissed' : 'pending'), order }
    } catch (e) {
      return { status: 'pending', error: e.message }
    }
  }

  if (payment.gateway === 'razorpay') {
    await loadScript('https://checkout.razorpay.com/v1/checkout.js')
    if (!window.Razorpay) throw new Error('Could not load the payment window. Please try again.')
    return new Promise((resolve) => {
      const rz = new window.Razorpay({
        key: payment.key_id,
        order_id: payment.razorpay_order_id,
        amount: payment.amount,
        currency: payment.currency || 'INR',
        name: storeName,
        description: 'Order ' + orderNo,
        prefill: payment.prefill || {},
        theme: { color: accent },
        handler: async (resp) => {
          try {
            const order = await api.post('/payments/razorpay/verify', {
              order_no: orderNo,
              razorpay_order_id: resp.razorpay_order_id,
              razorpay_payment_id: resp.razorpay_payment_id,
              razorpay_signature: resp.razorpay_signature,
            })
            resolve({ status: order.payment_status === 'paid' ? 'paid' : 'pending', order })
          } catch (e) {
            resolve({ status: 'failed', error: e.message })
          }
        },
        modal: { ondismiss: () => resolve({ status: 'dismissed' }) },
      })
      rz.on('payment.failed', () => { /* Razorpay lets the shopper retry inside the modal */ })
      rz.open()
    })
  }

  throw new Error('Unknown payment method.')
}
