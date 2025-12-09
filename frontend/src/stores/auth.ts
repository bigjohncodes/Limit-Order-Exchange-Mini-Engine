import { ref } from 'vue'
import { defineStore } from 'pinia'
import api from '@/services/api'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const token = ref(localStorage.getItem('token'))
  const isAuthenticated = ref(!!token.value)

  async function login(email: string, password: string) {
    const response = await api.post('/login', { email, password })
    token.value = response.data.access_token
    user.value = response.data.user
    isAuthenticated.value = true
    localStorage.setItem('token', token.value)
  }

  async function register(name: string, email: string, password: string, password_confirmation: string) {
    const response = await api.post('/register', { name, email, password, password_confirmation })
    token.value = response.data.access_token
    user.value = response.data.user
    isAuthenticated.value = true
    localStorage.setItem('token', token.value)
  }

  async function logout() {
    await api.post('/logout')
    token.value = null
    user.value = null
    isAuthenticated.value = false
    localStorage.removeItem('token')
  }

  return { user, token, isAuthenticated, login, register, logout }
})
