import { useState } from 'react'
import {
  Activity,
  Bot,
  Building2,
  Check,
  FolderKanban,
  Loader2,
  LogOut,
  MessageSquare,
  MessageSquarePlus,
  Sparkles,
  Trash2,
  Users,
  X,
} from 'lucide-react'
import { NavLink, useNavigate } from 'react-router-dom'
import { Badge } from '@/components/ui/badge'
import { useAuth } from '@/context/AuthContext'

export default function AppShell({
  children,
  onNewChat,
  conversations = [],
  activeConversationId = null,
  onSelectConversation,
  onDeleteConversation,
  loadingConversations = false,
}) {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [confirmDeleteId, setConfirmDeleteId] = useState(null)

  const handleNewChat = () => {
    setConfirmDeleteId(null)
    if (onNewChat) {
      onNewChat()
    }
    navigate('/copilot')
  }

  return (
    <div className="min-h-screen flex bg-neutral-50 text-neutral-900">
      <aside className="hidden md:flex md:w-68 md:flex-col md:border-r md:border-neutral-200 md:bg-white">
        <div className="flex h-14 items-center gap-2.5 border-b border-neutral-200 px-4">
          <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-neutral-900 text-white">
            <Bot className="h-4 w-4" />
          </div>
          <span className="font-semibold text-sm tracking-tight text-neutral-900">
            Campaign Copilot
          </span>
        </div>

        <div className="p-3">
          <button
            type="button"
            onClick={handleNewChat}
            className="flex w-full items-center justify-center gap-2 rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm font-medium text-neutral-800 hover:bg-neutral-100 cursor-pointer"
          >
            <MessageSquarePlus className="h-4 w-4" />
            New chat
          </button>
        </div>

        <nav className="space-y-1 px-3 py-1" aria-label="Primary">
          <NavLink
            to="/copilot"
            end={false}
            className={({ isActive }) =>
              `flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                isActive
                  ? 'bg-neutral-900 text-white'
                  : 'text-neutral-700 hover:bg-neutral-100'
              }`
            }
          >
            <Sparkles className="h-4 w-4" />
            AI Copilot
          </NavLink>

          <NavLink
            to="/campaigns"
            className={({ isActive }) =>
              `flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                isActive
                  ? 'bg-neutral-900 text-white'
                  : 'text-neutral-700 hover:bg-neutral-100'
              }`
            }
          >
            <FolderKanban className="h-4 w-4" />
            Campaigns
          </NavLink>

          <NavLink
            to="/participants"
            className={({ isActive }) =>
              `flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                isActive
                  ? 'bg-neutral-900 text-white'
                  : 'text-neutral-700 hover:bg-neutral-100'
              }`
            }
          >
            <Users className="h-4 w-4" />
            Participants
          </NavLink>

          <NavLink
            to="/audit-logs"
            className={({ isActive }) =>
              `flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                isActive
                  ? 'bg-neutral-900 text-white'
                  : 'text-neutral-700 hover:bg-neutral-100'
              }`
            }
          >
            <Activity className="h-4 w-4" />
            Activity Logs
          </NavLink>
        </nav>

        <div className="mt-3 flex-1 overflow-y-auto border-t border-neutral-200 px-3 py-3">
          <p className="px-2 pb-2 text-[11px] font-medium uppercase tracking-wider text-neutral-400">
            Recent conversations
          </p>

          {loadingConversations ? (
            <div className="flex items-center gap-2 px-2 py-2 text-xs text-neutral-500">
              <Loader2 className="h-3.5 w-3.5 animate-spin" />
              Loading...
            </div>
          ) : conversations.length === 0 ? (
            <p className="px-2 py-2 text-xs text-neutral-400">
              No saved conversations yet.
            </p>
          ) : (
            <ul className="space-y-1">
              {conversations.map((conv) => {
                const isSelected = Number(activeConversationId) === conv.id
                const isConfirming = confirmDeleteId === conv.id

                return (
                  <li key={conv.id} className="group relative flex items-center">
                    <button
                      type="button"
                      onClick={() => {
                        setConfirmDeleteId(null)
                        if (onSelectConversation) {
                          onSelectConversation(conv.id)
                        } else {
                          navigate(`/copilot/${conv.id}`)
                        }
                      }}
                      className={`flex flex-1 items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs transition-colors min-w-0 cursor-pointer ${
                        isSelected
                          ? 'bg-neutral-100 font-medium text-neutral-900'
                          : 'text-neutral-600 hover:bg-neutral-50 hover:text-neutral-900'
                      }`}
                    >
                      <MessageSquare className="h-3.5 w-3.5 shrink-0 text-neutral-400" />
                      <span className="truncate">{conv.title}</span>
                    </button>

                    {onDeleteConversation && (
                      <div className="ml-1 flex items-center">
                        {isConfirming ? (
                          <div className="flex items-center gap-0.5">
                            <button
                              type="button"
                              aria-label="Confirm delete conversation"
                              onClick={() => {
                                setConfirmDeleteId(null)
                                onDeleteConversation(conv.id)
                              }}
                              className="rounded p-1 text-red-600 hover:bg-red-50 cursor-pointer"
                            >
                              <Check className="h-3.5 w-3.5" />
                            </button>
                            <button
                              type="button"
                              aria-label="Cancel delete conversation"
                              onClick={() => setConfirmDeleteId(null)}
                              className="rounded p-1 text-neutral-500 hover:bg-neutral-100 cursor-pointer"
                            >
                              <X className="h-3.5 w-3.5" />
                            </button>
                          </div>
                        ) : (
                          <button
                            type="button"
                            aria-label="Delete conversation"
                            onClick={() => setConfirmDeleteId(conv.id)}
                            className="rounded p-1 text-neutral-400 opacity-0 group-hover:opacity-100 hover:text-red-600 hover:bg-neutral-100 cursor-pointer"
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                          </button>
                        )}
                      </div>
                    )}
                  </li>
                )
              })}
            </ul>
          )}
        </div>

        <div className="border-t border-neutral-200 p-4 space-y-3">
          <Badge variant="neutral" className="w-full justify-start py-1">
            <Building2 className="h-3.5 w-3.5 shrink-0" />
            <span className="truncate">{user?.brand?.name}</span>
          </Badge>

          <div className="text-xs">
            <p className="font-medium text-neutral-900 truncate">{user?.name}</p>
            <p className="text-neutral-500 truncate">{user?.email}</p>
          </div>

          <button
            type="button"
            onClick={logout}
            className="flex w-full items-center justify-center gap-2 rounded-lg border border-neutral-200 bg-white px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-100 cursor-pointer"
          >
            <LogOut className="h-3.5 w-3.5" />
            Sign out
          </button>
        </div>
      </aside>

      <div className="flex flex-1 flex-col min-w-0">
        <header className="flex md:hidden items-center justify-between border-b border-neutral-200 bg-white px-4 py-3">
          <div className="flex items-center gap-2">
            <div className="flex h-7 w-7 items-center justify-center rounded-md bg-neutral-900 text-white">
              <Bot className="h-4 w-4" />
            </div>
            <span className="font-semibold text-sm">Campaign Copilot</span>
            <Badge variant="neutral">{user?.brand?.name}</Badge>
          </div>

          <div className="flex items-center gap-2">
            <NavLink
              to="/copilot"
              className="rounded-md border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-700"
            >
              Copilot
            </NavLink>
            <NavLink
              to="/campaigns"
              className="rounded-md border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-700"
            >
              Campaigns
            </NavLink>
            <NavLink
              to="/participants"
              className="rounded-md border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-700"
            >
              Participants
            </NavLink>
            <NavLink
              to="/audit-logs"
              className="rounded-md border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-700"
            >
              Logs
            </NavLink>
            <button
              type="button"
              onClick={logout}
              aria-label="Sign out"
              className="rounded-md border border-neutral-200 p-1.5 text-neutral-700 cursor-pointer"
            >
              <LogOut className="h-3.5 w-3.5" />
            </button>
          </div>
        </header>

        <div className="flex-1 flex flex-col min-h-0">{children}</div>
      </div>
    </div>
  )
}
