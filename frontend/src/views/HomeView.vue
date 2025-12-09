<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import api from '@/services/api'
import { toast } from 'vue3-toastify'

const router = useRouter()
const authStore = useAuthStore()

const profile = ref({ balance: '0', assets: [] as any[] })
const orderbook = ref({ buy: [] as any[], sell: [] as any[] })
const myOrders = ref([] as any[])

const orderForm = ref({
  symbol: 'BTC',
  side: 'buy',
  price: '',
  amount: '',
})

const filters = ref({
  symbol: 'all',
  side: 'all',
  status: 'all',
})

onMounted(async () => {
  await loadProfile()
  await loadOrderbook()
  await loadMyOrders()
})

const filteredOrders = computed(() => {
  return myOrders.value.filter((order) => {
    const symbolMatch = filters.value.symbol === 'all' || order.symbol === filters.value.symbol
    const sideMatch = filters.value.side === 'all' || order.side === filters.value.side
    const statusMatch = filters.value.status === 'all' || order.status === parseInt(filters.value.status)
    return symbolMatch && sideMatch && statusMatch
  })
})

async function loadProfile() {
  try {
    const response = await api.get('/profile')
    profile.value = response.data
  } catch (error) {
    console.error('Failed to load profile', error)
    toast.error('Failed to load profile', { autoClose: 5000 })
  }
}

async function loadOrderbook() {
  try {
    const response = await api.get(`/orders?symbol=${orderForm.value.symbol}`)
    orderbook.value = response.data
  } catch (error) {
    console.error('Failed to load orderbook', error)
    toast.error('Failed to load orderbook', { autoClose: 5000 })
  }
}

async function loadMyOrders() {
  try {
    const response = await api.get('/my-orders')
    myOrders.value = response.data
  } catch (error) {
    console.error('Failed to load orders', error)
    toast.error('Failed to load orders', { autoClose: 5000 })
  }
}

async function placeOrder() {
  try {
    await api.post('/orders', orderForm.value)
    orderForm.value.price = ''
    orderForm.value.amount = ''
    await Promise.all([loadProfile(), loadOrderbook(), loadMyOrders()])
    toast.success('Order placed successfully!', { autoClose: 5000 })
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to place order', { autoClose: 5000 })
  }
}

async function cancelOrder(orderId: number) {
  try {
    await api.post(`/orders/${orderId}/cancel`)
    await Promise.all([loadProfile(), loadOrderbook(), loadMyOrders()])
    toast.success('Order cancelled successfully!', { autoClose: 5000 })
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to cancel order', { autoClose: 5000 })
  }
}

function getBTCBalance() {
  const btc = profile.value.assets.find((a: any) => a.symbol === 'BTC')
  return btc ? btc.amount : '0.00000000'
}

function getETHBalance() {
  const eth = profile.value.assets.find((a: any) => a.symbol === 'ETH')
  return eth ? eth.amount : '0.00000000'
}

function calculateTotal() {
  const price = parseFloat(orderForm.value.price) || 0
  const amount = parseFloat(orderForm.value.amount) || 0
  return (price * amount).toFixed(2)
}

function calculateCommission() {
  const total = parseFloat(calculateTotal())
  return (total * 0.015).toFixed(2)
}

function calculateFinalAmount() {
  const total = parseFloat(calculateTotal())
  const commission = parseFloat(calculateCommission())
  if (orderForm.value.side === 'buy') {
    return (total + commission).toFixed(2)
  } else {
    return (total - commission).toFixed(2)
  }
}

function getVolumeLabel() {
  return orderForm.value.side === 'buy' ? 'Total to Pay (USD)' : 'You Will Receive (USD)'
}

function getStatusText(status: number) {
  switch (status) {
    case 1:
      return 'OPEN'
    case 2:
      return 'FILLED'
    case 3:
      return 'CANCELLED'
    default:
      return 'UNKNOWN'
  }
}

async function logout() {
  await authStore.logout()
  router.push('/login')
}
</script>

<template>
  <div class="min-h-screen bg-gray-100 p-6">
    <div class="max-w-7xl mx-auto">
      <div class="bg-white rounded-lg shadow-md p-6 mb-6">
        <div class="flex justify-between items-center mb-4">
          <h1 class="text-3xl font-bold">Exchange Dashboard</h1>
          <button
            @click="logout"
            class="bg-red-500 text-white px-4 py-2 rounded-md hover:bg-red-600"
          >
            Logout
          </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
          <div class="bg-blue-50 p-4 rounded-lg">
            <h3 class="text-sm font-semibold text-gray-600 mb-1">USD Balance</h3>
            <p class="text-2xl font-bold">${{ profile.balance }}</p>
          </div>
          <div class="bg-green-50 p-4 rounded-lg">
            <h3 class="text-sm font-semibold text-gray-600 mb-1">BTC Balance</h3>
            <p class="text-2xl font-bold">{{ getBTCBalance() }}</p>
          </div>
          <div class="bg-purple-50 p-4 rounded-lg">
            <h3 class="text-sm font-semibold text-gray-600 mb-1">ETH Balance</h3>
            <p class="text-2xl font-bold">{{ getETHBalance() }}</p>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <div class="bg-white rounded-lg shadow-md p-6">
          <h2 class="text-2xl font-bold mb-4">Place Order</h2>
          <form @submit.prevent="placeOrder">
            <div class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">Symbol</label>
              <select
                v-model="orderForm.symbol"
                class="w-full px-3 py-2 border border-gray-300 rounded-md text-gray-900 bg-white"
                @change="loadOrderbook"
              >
                <option value="BTC">BTC</option>
                <option value="ETH">ETH</option>
              </select>
            </div>
            <div class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">Side</label>
              <select
                v-model="orderForm.side"
                class="w-full px-3 py-2 border border-gray-300 rounded-md text-gray-900 bg-white"
              >
                <option value="buy">Buy</option>
                <option value="sell">Sell</option>
              </select>
            </div>
            <div class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">Price (USD)</label>
              <input
                v-model="orderForm.price"
                type="number"
                step="0.00000001"
                required
                class="w-full px-3 py-2 border border-gray-300 rounded-md text-gray-900 bg-white"
              />
            </div>
            <div class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">Amount</label>
              <input
                v-model="orderForm.amount"
                type="number"
                step="0.00000001"
                required
                class="w-full px-3 py-2 border border-gray-300 rounded-md text-gray-900 bg-white"
              />
            </div>
            <div class="mb-4 p-4 bg-gray-50 rounded-md border border-gray-200">
              <h3 class="text-sm font-bold text-gray-700 mb-2">Order Preview</h3>
              <div class="space-y-1">
                <div class="flex justify-between text-sm">
                  <span class="text-gray-600">Volume:</span>
                  <span class="font-semibold text-gray-900">{{ orderForm.amount || '0' }} {{ orderForm.symbol }}</span>
                </div>
                <div class="flex justify-between text-sm">
                  <span class="text-gray-600">Price per {{ orderForm.symbol }}:</span>
                  <span class="font-semibold text-gray-900">${{ orderForm.price || '0' }}</span>
                </div>
                <div class="flex justify-between text-sm">
                  <span class="text-gray-600">Subtotal:</span>
                  <span class="font-semibold text-gray-900">${{ calculateTotal() }}</span>
                </div>
                <div class="flex justify-between text-sm">
                  <span class="text-gray-600">Commission (1.5%):</span>
                  <span class="font-semibold text-gray-900">${{ calculateCommission() }}</span>
                </div>
                <div class="border-t border-gray-300 mt-2 pt-2"></div>
                <div class="flex justify-between text-sm">
                  <span class="font-bold text-gray-700">{{ getVolumeLabel() }}:</span>
                  <span class="font-bold text-lg" :class="orderForm.side === 'buy' ? 'text-red-600' : 'text-green-600'">${{ calculateFinalAmount() }}</span>
                </div>
              </div>
            </div>
            <button
              type="submit"
              :class="orderForm.side === 'buy' ? 'bg-green-500 hover:bg-green-600' : 'bg-red-500 hover:bg-red-600'"
              class="w-full text-white py-2 px-4 rounded-md transition"
            >
              {{ orderForm.side === 'buy' ? 'Place Buy Order' : 'Place Sell Order' }}
            </button>
          </form>
        </div>

        <div class="bg-white rounded-lg shadow-md p-6">
          <h2 class="text-2xl font-bold mb-4">Order Book - {{ orderForm.symbol }}</h2>
          <div class="grid grid-cols-2 gap-4">
            <div>
              <h3 class="font-bold text-green-600 mb-2">Buy Orders</h3>
              <div class="space-y-2">
                <div
                  v-for="order in orderbook.buy"
                  :key="order.id"
                  class="bg-green-50 p-2 rounded text-sm"
                >
                  <div class="flex justify-between">
                    <span>{{ order.amount }}</span>
                    <span class="font-semibold">${{ order.price }}</span>
                  </div>
                </div>
                <p v-if="orderbook.buy.length === 0" class="text-gray-500 text-sm">No buy orders</p>
              </div>
            </div>
            <div>
              <h3 class="font-bold text-red-600 mb-2">Sell Orders</h3>
              <div class="space-y-2">
                <div
                  v-for="order in orderbook.sell"
                  :key="order.id"
                  class="bg-red-50 p-2 rounded text-sm"
                >
                  <div class="flex justify-between">
                    <span>{{ order.amount }}</span>
                    <span class="font-semibold">${{ order.price }}</span>
                  </div>
                </div>
                <p v-if="orderbook.sell.length === 0" class="text-gray-500 text-sm">No sell orders</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-lg shadow-md p-6">
        <h2 class="text-2xl font-bold mb-4">My Orders</h2>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
          <div>
            <label class="block text-gray-700 text-sm font-bold mb-2">Filter by Symbol</label>
            <select
              v-model="filters.symbol"
              class="w-full px-3 py-2 border border-gray-300 rounded-md text-gray-900 bg-white"
            >
              <option value="all">All Symbols</option>
              <option value="BTC">BTC</option>
              <option value="ETH">ETH</option>
            </select>
          </div>
          <div>
            <label class="block text-gray-700 text-sm font-bold mb-2">Filter by Side</label>
            <select
              v-model="filters.side"
              class="w-full px-3 py-2 border border-gray-300 rounded-md text-gray-900 bg-white"
            >
              <option value="all">All Sides</option>
              <option value="buy">Buy</option>
              <option value="sell">Sell</option>
            </select>
          </div>
          <div>
            <label class="block text-gray-700 text-sm font-bold mb-2">Filter by Status</label>
            <select
              v-model="filters.status"
              class="w-full px-3 py-2 border border-gray-300 rounded-md text-gray-900 bg-white"
            >
              <option value="all">All Statuses</option>
              <option value="1">Open</option>
              <option value="2">Filled</option>
              <option value="3">Cancelled</option>
            </select>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-full">
            <thead class="bg-gray-50">
              <tr>
                <th class="px-4 py-2 text-left">Symbol</th>
                <th class="px-4 py-2 text-left">Side</th>
                <th class="px-4 py-2 text-left">Price</th>
                <th class="px-4 py-2 text-left">Amount</th>
                <th class="px-4 py-2 text-left">Status</th>
                <th class="px-4 py-2 text-left">Action</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="order in filteredOrders" :key="order.id" class="border-t">
                <td class="px-4 py-2">{{ order.symbol }}</td>
                <td class="px-4 py-2">
                  <span :class="order.side === 'buy' ? 'text-green-600' : 'text-red-600'">
                    {{ order.side.toUpperCase() }}
                  </span>
                </td>
                <td class="px-4 py-2">${{ order.price }}</td>
                <td class="px-4 py-2">{{ order.amount }}</td>
                <td class="px-4 py-2">
                  <span
                    :class="{
                      'text-yellow-600': order.status === 1,
                      'text-green-600': order.status === 2,
                      'text-gray-600': order.status === 3,
                    }"
                  >
                    {{ getStatusText(order.status) }}
                  </span>
                </td>
                <td class="px-4 py-2">
                  <button
                    v-if="order.status === 1"
                    @click="cancelOrder(order.id)"
                    class="bg-red-500 text-white px-3 py-1 rounded text-sm hover:bg-red-600"
                  >
                    Cancel
                  </button>
                </td>
              </tr>
              <tr v-if="filteredOrders.length === 0">
                <td colspan="6" class="px-4 py-4 text-center text-gray-500">
                  {{ myOrders.length === 0 ? 'No orders yet' : 'No orders match the selected filters' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</template>
