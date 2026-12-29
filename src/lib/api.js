const TOKEN_KEY = 'klas_token'

export const API_MODE = import.meta.env.VITE_API_MODE === 'real' ? 'real' : 'mock'
export const isMockApi = API_MODE === 'mock'

export class ApiError extends Error {
  constructor(code, message, status) {
    super(message)
    this.code = code
    this.status = status
  }
}

export function getToken() {
  try {
    return localStorage.getItem(TOKEN_KEY) || ''
  } catch {
    return ''
  }
}

export function setToken(token) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token)
    else localStorage.removeItem(TOKEN_KEY)
  } catch {
    // Storage can be blocked in private mode. The session still works in memory.
  }
}

export async function api(path, { method = 'GET', body, auth = true, keepalive = false } = {}) {
  if (API_MODE === 'mock') {
    const { mockRequest } = await import('../mocks/mockApi.js')
    return mockRequest(path, { method, body, auth, keepalive })
  }

  const headers = { Accept: 'application/json' }
  if (body !== undefined) headers['Content-Type'] = 'application/json'
  const token = getToken()
  if (auth && token) headers.Authorization = `Bearer ${token}`

  let response
  try {
    response = await fetch(path, {
      method,
      headers,
      keepalive,
      body: body !== undefined ? JSON.stringify(body) : undefined,
    })
  } catch {
    throw new ApiError('network', 'Could not reach the server. Check your connection and try again.', 0)
  }

  let data = {}
  try {
    data = await response.json()
  } catch {
    data = {}
  }

  if (!response.ok) {
    throw new ApiError(
      data?.error?.code || 'error',
      data?.error?.message || 'Something went wrong. Try again.',
      response.status
    )
  }
  return data
}
