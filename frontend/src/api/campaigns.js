import apiClient from '@/api/client'

export async function fetchCampaigns(params = {}) {
  const cleanParams = Object.fromEntries(
    Object.entries(params).filter(
      ([, value]) => value !== '' && value !== null && value !== undefined,
    ),
  )

  const response = await apiClient.get('/campaigns', { params: cleanParams })
  return response.data
}

export async function fetchCampaign(campaignId) {
  const response = await apiClient.get(`/campaigns/${campaignId}`)
  return response.data.data
}

export async function approveCampaign(campaignId, { revision, conversationId = null }) {
  const payload = { revision }
  if (conversationId) {
    payload.conversation_id = conversationId
  }

  const response = await apiClient.post(`/campaigns/${campaignId}/approve`, payload)
  return response.data
}

export async function rejectCampaign(campaignId, { reason = null, conversationId = null } = {}) {
  const payload = {}
  if (reason) {
    payload.reason = reason
  }
  if (conversationId) {
    payload.conversation_id = conversationId
  }

  const response = await apiClient.post(`/campaigns/${campaignId}/reject`, payload)
  return response.data
}

export async function sendCampaign(campaignId, { conversationId = null } = {}) {
  const payload = {}
  if (conversationId) {
    payload.conversation_id = conversationId
  }

  const response = await apiClient.post(`/campaigns/${campaignId}/send`, payload)
  return response.data
}

export async function fetchDeliveryStatus(campaignId) {
  const response = await apiClient.get(`/campaigns/${campaignId}/delivery-status`)
  return response.data.data
}
