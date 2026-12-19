import { useCallback, useEffect, useRef, useState } from 'react'
import { AlertCircle, Bot, Loader2, Send, Sparkles } from 'lucide-react'
import { useNavigate, useParams } from 'react-router-dom'
import { sendAgentMessage } from '@/api/agent'
import {
  deleteConversation,
  fetchConversation,
  fetchConversations,
} from '@/api/conversations'
import CampaignDraftCard from '@/components/copilot/CampaignDraftCard'
import CampaignStatsCard from '@/components/copilot/CampaignStatsCard'
import ParticipantResultsCard from '@/components/copilot/ParticipantResultsCard'
import ToolExecutionIndicator from '@/components/copilot/ToolExecutionIndicator'
import AppShell from '@/components/layout/AppShell'
import { Badge } from '@/components/ui/badge'
import { useAuth } from '@/context/AuthContext'

const SUGGESTED_PROMPTS = [
  "Find attendees who haven't reviewed last week's webinar.",
  "Create a feedback reminder for last week's webinar attendees who haven't reviewed.",
  'Show statistics for my latest sent campaign.',
]

export default function CopilotPage() {
  const { user } = useAuth()
  const { conversationId: routeConvId } = useParams()
  const navigate = useNavigate()

  const [conversations, setConversations] = useState([])
  const [loadingConversations, setLoadingConversations] = useState(true)
  const [activeConversationId, setActiveConversationId] = useState(
    routeConvId ? Number(routeConvId) : null,
  )
  const [loadingHistory, setLoadingHistory] = useState(false)

  const [messages, setMessages] = useState([])
  const [input, setInput] = useState('')
  const [sending, setSending] = useState(false)
  const [errorBanner, setErrorBanner] = useState('')
  const bottomRef = useRef(null)

  const loadConversationsList = useCallback(async () => {
    if (!user?.id) return
    setLoadingConversations(true)
    try {
      const res = await fetchConversations()
      setConversations(res.data || [])
    } catch {
      setConversations([])
    } finally {
      setLoadingConversations(false)
    }
  }, [user?.id])

  // Clear state and reload conversation list when admin/brand changes
  useEffect(() => {
    setConversations([])
    setMessages([])
    setInput('')
    setErrorBanner('')
    loadConversationsList()
  }, [user?.id, user?.brand_id, loadConversationsList])

  // Load selected conversation history from route param
  useEffect(() => {
    const parsedId = routeConvId ? Number(routeConvId) : null
    setActiveConversationId(parsedId)

    if (!parsedId) {
      setMessages([])
      return
    }

    let cancelled = false
    setLoadingHistory(true)
    setErrorBanner('')

    fetchConversation(parsedId)
      .then((conv) => {
        if (cancelled) return
        const mapped = (conv.messages || []).map((m) => ({
          id: m.id,
          role: m.role,
          status: m.status,
          content: m.content,
          toolExecutions: m.tool_executions || [],
          artifacts: m.artifacts || [],
        }))
        setMessages(mapped)
      })
      .catch(() => {
        if (!cancelled) {
          setErrorBanner('Conversation could not be loaded.')
          navigate('/copilot', { replace: true })
        }
      })
      .finally(() => {
        if (!cancelled) setLoadingHistory(false)
      })

    return () => {
      cancelled = true
    }
  }, [routeConvId, navigate])

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth' })
  }, [messages, sending])

  const submitMessage = async (text) => {
    const trimmed = text.trim()
    if (!trimmed || sending) return

    setErrorBanner('')
    setInput('')
    setSending(true)

    const clientMessageId =
      typeof crypto !== 'undefined' && crypto.randomUUID
        ? crypto.randomUUID()
        : `msg-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`

    const tempUserId = `u-${clientMessageId}`
    setMessages((prev) => [
      ...prev,
      { id: tempUserId, role: 'user', content: trimmed },
    ])

    try {
      const response = await sendAgentMessage({
        message: trimmed,
        conversationId: activeConversationId,
        clientMessageId,
      })

      const newConvId = response.conversation_id
      if (newConvId && newConvId !== activeConversationId) {
        setActiveConversationId(newConvId)
        navigate(`/copilot/${newConvId}`, { replace: true })
      }

      loadConversationsList()

      setMessages((prev) => [
        ...prev,
        {
          id: response.assistant_message_id || `a-${response.request_id}`,
          role: 'assistant',
          status: response.status,
          content: response.message,
          toolExecutions: response.tool_executions || [],
          artifacts: response.artifacts || [],
        },
      ])
    } catch (error) {
      const status = error.response?.status
      const data = error.response?.data

      let message = 'Unable to complete your request. Please try again.'
      if (status === 422 && data?.errors?.message?.[0]) {
        message = data.errors.message[0]
      } else if (status === 429) {
        message = data?.message || 'Too many requests. Please wait a moment.'
      } else if (status === 409) {
        message =
          data?.message ||
          'Another request is currently processing in this conversation.'
      } else if (error.code === 'ECONNABORTED') {
        message = 'The request timed out while waiting for the AI agent.'
      } else if (data?.message) {
        message = data.message
      }

      setErrorBanner(message)
      setMessages((prev) => [
        ...prev,
        { id: `err-${Date.now()}`, role: 'error', content: message },
      ])
    } finally {
      setSending(false)
    }
  }

  const handleKeyDown = (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault()
      submitMessage(input)
    }
  }

  const handleNewChat = () => {
    setActiveConversationId(null)
    setMessages([])
    setInput('')
    setErrorBanner('')
    navigate('/copilot')
  }

  const handleDeleteConversation = async (id) => {
    try {
      await deleteConversation(id)
      setConversations((prev) => prev.filter((c) => c.id !== id))
      if (Number(activeConversationId) === id) {
        handleNewChat()
      }
    } catch {
      setErrorBanner('Unable to delete conversation.')
    }
  }

  return (
    <AppShell
      onNewChat={handleNewChat}
      conversations={conversations}
      activeConversationId={activeConversationId}
      onSelectConversation={(id) => navigate(`/copilot/${id}`)}
      onDeleteConversation={handleDeleteConversation}
      loadingConversations={loadingConversations}
    >
      <div className="flex flex-1 flex-col min-h-0">
        <div className="flex-1 overflow-y-auto px-4 py-6 sm:px-6">
          <div className="mx-auto max-w-3xl space-y-6">
            {loadingHistory ? (
              <div className="flex items-center justify-center py-12 text-sm text-neutral-500">
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                Loading conversation...
              </div>
            ) : messages.length === 0 ? (
              <div className="py-12 space-y-6">
                <div className="space-y-2">
                  <div className="flex items-center gap-2.5">
                    <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-neutral-900 text-white">
                      <Sparkles className="h-5 w-5" />
                    </div>
                    <h1 className="text-xl font-semibold text-neutral-900">
                      Campaign Copilot
                    </h1>
                    <Badge variant="neutral">{user?.brand?.name}</Badge>
                  </div>
                  <p className="text-sm text-neutral-600 leading-relaxed">
                    Ask Campaign Copilot to search participants, create or
                    refine campaign drafts, or inspect simulated delivery
                    statistics using natural language.
                  </p>
                </div>

                <div className="space-y-2">
                  <p className="text-xs font-medium text-neutral-500 uppercase tracking-wider">
                    Suggested prompts
                  </p>
                  <div className="grid gap-2">
                    {SUGGESTED_PROMPTS.map((prompt) => (
                      <button
                        key={prompt}
                        type="button"
                        onClick={() => submitMessage(prompt)}
                        disabled={sending}
                        className="rounded-xl border border-neutral-200 bg-white px-4 py-3 text-left text-sm text-neutral-800 hover:border-neutral-300 hover:bg-neutral-50 transition-colors cursor-pointer disabled:opacity-50"
                      >
                        {prompt}
                      </button>
                    ))}
                  </div>
                </div>
              </div>
            ) : (
              messages.map((msg) => {
                if (msg.role === 'user') {
                  return (
                    <div key={msg.id} className="flex justify-end">
                      <div className="max-w-xl rounded-2xl bg-neutral-900 px-4 py-2.5 text-sm text-white whitespace-pre-wrap">
                        {msg.content}
                      </div>
                    </div>
                  )
                }

                if (msg.role === 'error') {
                  return (
                    <div
                      key={msg.id}
                      role="alert"
                      className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
                    >
                      <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                      <span>{msg.content}</span>
                    </div>
                  )
                }

                return (
                  <div key={msg.id} className="flex items-start gap-3">
                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-white text-neutral-700">
                      <Bot className="h-4 w-4" />
                    </div>

                    <div className="flex-1 space-y-3 min-w-0">
                      <ToolExecutionIndicator executions={msg.toolExecutions} />

                      <div className="rounded-xl border border-neutral-200 bg-white px-4 py-3 text-sm text-neutral-800 whitespace-pre-wrap leading-relaxed">
                        {msg.content}
                      </div>

                      {msg.artifacts?.map((artifact, index) => {
                        if (artifact.type === 'participant_results') {
                          return (
                            <ParticipantResultsCard
                              key={`art-${index}`}
                              data={artifact.data}
                            />
                          )
                        }
                        if (artifact.type === 'campaign_draft') {
                          return (
                            <CampaignDraftCard
                              key={`art-${index}-${artifact.data?.campaign_id}-${artifact.data?.status}-${artifact.data?.revision}`}
                              data={artifact.data}
                              conversationId={activeConversationId}
                              onCampaignUpdated={(updated) => {
                                setMessages((prev) =>
                                  prev.map((m) => ({
                                    ...m,
                                    artifacts: (m.artifacts || []).map((a) =>
                                      a.type === 'campaign_draft' &&
                                      a.data?.campaign_id === updated.campaign_id
                                        ? {
                                            ...a,
                                            data: { ...a.data, ...updated },
                                          }
                                        : a,
                                    ),
                                  })),
                                )
                              }}
                            />
                          )
                        }
                        if (
                          artifact.type === 'campaign_stats' ||
                          artifact.type === 'campaign_delivery'
                        ) {
                          return (
                            <CampaignStatsCard
                              key={`art-${index}`}
                              data={artifact.data}
                            />
                          )
                        }
                        if (
                          artifact.type === 'clarification' &&
                          Array.isArray(artifact.data?.options) &&
                          artifact.data.options.length > 0
                        ) {
                          return (
                            <div
                              key={`art-${index}`}
                              className="rounded-xl border border-neutral-200 bg-white p-3 space-y-2"
                            >
                              <p className="text-xs font-medium text-neutral-600">
                                Matching events:
                              </p>
                              <div className="flex flex-wrap gap-2">
                                {artifact.data.options.map((opt) => (
                                  <button
                                    key={opt.id}
                                    type="button"
                                    disabled={sending}
                                    onClick={() =>
                                      submitMessage(
                                        `Use event ID ${opt.id} (${opt.title})`,
                                      )
                                    }
                                    className="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-1.5 text-xs font-medium text-neutral-800 hover:bg-neutral-100 cursor-pointer"
                                  >
                                    {opt.title} ({opt.date})
                                  </button>
                                ))}
                              </div>
                            </div>
                          )
                        }

                        return null
                      })}
                    </div>
                  </div>
                )
              })
            )}

            {sending && (
              <div className="flex items-center gap-3 text-sm text-neutral-600">
                <div className="flex h-8 w-8 items-center justify-center rounded-lg border border-neutral-200 bg-white">
                  <Loader2 className="h-4 w-4 animate-spin text-neutral-700" />
                </div>
                <span>Processing your request with Campaign Copilot...</span>
              </div>
            )}

            <div ref={bottomRef} />
          </div>
        </div>

        <div className="border-t border-neutral-200 bg-white px-4 py-3 sm:px-6">
          <div className="mx-auto max-w-3xl">
            {errorBanner && (
              <p className="mb-2 text-xs text-red-600">{errorBanner}</p>
            )}
            <form
              onSubmit={(e) => {
                e.preventDefault()
                submitMessage(input)
              }}
              className="flex items-end gap-2"
            >
              <textarea
                rows={2}
                value={input}
                onChange={(e) => setInput(e.target.value)}
                onKeyDown={handleKeyDown}
                disabled={sending}
                placeholder="Ask Campaign Copilot (e.g., Find attendees who haven't reviewed last week's webinar)..."
                className="flex-1 resize-none rounded-xl border border-neutral-300 bg-white px-3.5 py-2.5 text-sm text-neutral-900 placeholder:text-neutral-400 focus:border-neutral-900 focus:outline-none disabled:bg-neutral-100"
              />
              <button
                type="submit"
                disabled={sending || !input.trim()}
                aria-label="Send message"
                className="inline-flex h-10 items-center gap-1.5 rounded-xl bg-neutral-900 px-4 text-sm font-medium text-white hover:bg-neutral-800 disabled:opacity-50 cursor-pointer"
              >
                {sending ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <Send className="h-4 w-4" />
                )}
                Send
              </button>
            </form>
            <p className="mt-1.5 text-[11px] text-neutral-400">
              Press Enter to send, Shift+Enter for a new line.
            </p>
          </div>
        </div>
      </div>
    </AppShell>
  )
}
