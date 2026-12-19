import apiClient from '@/api/client'

export async function fetchAuditLogs(params = {}) {
  const cleanParams = Object.fromEntries(
    Object.entries(params).filter(
      ([, value]) => value !== '' && value !== null && value !== undefined,
    ),
  )

  const response = await apiClient.get('/audit-logs', { params: cleanParams })
  return response.data
}
