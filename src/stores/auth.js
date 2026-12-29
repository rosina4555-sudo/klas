import { reactive, computed } from 'vue'
import { api, getToken, setToken } from '../lib/api'

const state = reactive({
  user: null,
  ready: false,
})

let initPromise = null

async function init() {
  if (state.ready) return
  if (!initPromise) {
    initPromise = (async () => {
      if (getToken()) {
        try {
          const { user } = await api('/api/auth/me')
          state.user = user
        } catch (error) {
          if (error.status === 401) {
            setToken('')
            state.user = null
          }
        }
      }
      state.ready = true
    })()
  }
  return initPromise
}

function applySession(session) {
  setToken(session.token)
  state.user = session.user
  state.ready = true
}

async function login(email, password) {
  const session = await api('/api/auth/login', { method: 'POST', body: { email, password }, auth: false })
  applySession(session)
  return session.user
}

async function register(name, email, password) {
  const session = await api('/api/auth/register', {
    method: 'POST',
    body: { name, email, password },
    auth: false,
  })
  applySession(session)
  return session.user
}

async function logout() {
  try {
    await api('/api/auth/logout', { method: 'POST' })
  } catch {
    // Sign out locally even if the server cannot be reached.
  }
  setToken('')
  state.user = null
}

export function useAuth() {
  return {
    state,
    user: computed(() => state.user),
    isLoggedIn: computed(() => state.user !== null),
    init,
    login,
    register,
    logout,
  }
}
