import apiClient from '@/api/client'

export async function fetchConversations(params = { per_page: 25 }) {
  const response = await apiClient.get('/conversations', { params })
  return response.data
}

export async function createConversation(title = null) {
  const response = await apiClient.post('/conversations', title ? { title } : {})
  return response.data.data
}

export async function fetchConversation(id) {
  const response = await apiClient.get(`/conversations/${id}`)
  return response.data.data
}

export async function deleteConversation(id) {
  await apiClient.delete(`/conversations/${id}`)
}
