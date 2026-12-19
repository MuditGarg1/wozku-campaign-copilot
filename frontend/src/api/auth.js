import apiClient, { fetchCsrfCookie } from '@/api/client'

export async function loginAdmin({ email, password }) {
  await fetchCsrfCookie()
  const response = await apiClient.post('/login', { email, password })
  return response.data.data
}

export async function fetchCurrentAdmin() {
  const response = await apiClient.get('/me')
  return response.data.data
}

export async function logoutAdmin() {
  await apiClient.post('/logout')
}
