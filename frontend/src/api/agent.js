import apiClient from '@/api/client'

export async function sendAgentMessage({
  message,
  conversationId = null,
  clientMessageId = null,
}) {
  const payload = { message }
  if (conversationId) {
    payload.conversation_id = conversationId
  }
  if (clientMessageId) {
    payload.client_message_id = clientMessageId
  }

  const response = await apiClient.post('/agent/chat', payload, {
    timeout: 65000,
  })

  return response.data
}
