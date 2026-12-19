import apiClient from '@/api/client'

export async function fetchParticipants(params = {}) {
  const cleanParams = Object.fromEntries(
    Object.entries(params).filter(
      ([, value]) => value !== '' && value !== null && value !== undefined,
    ),
  )

  const response = await apiClient.get('/participants', { params: cleanParams })
  return response.data
}

export async function fetchEvents(params = { per_page: 50 }) {
  const response = await apiClient.get('/events', { params })
  return response.data
}
