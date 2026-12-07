import { afterEach, describe, expect, it, vi } from 'vitest'
import { RateLimitError, request, setToken, setUnauthorizedHandler, ValidationError } from './http'

function mockFetch(status: number, body: unknown = {}, headers: Record<string, string> = {}) {
  const fetchMock = vi.fn().mockResolvedValue(
    new Response(status === 204 ? null : JSON.stringify(body), { status, headers }),
  )
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

describe('request', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    setToken(null)
  })

  it('envia o token Bearer e a query string', async () => {
    const fetchMock = mockFetch(200, { data: [] })
    setToken('1|abc')

    await request('/rooms', { query: { mine: 1, cursor: null } })

    const [url, init] = fetchMock.mock.calls[0]!
    expect(String(url)).toMatch(/\/api\/v1\/rooms\?mine=1$/)
    expect(init.headers.Authorization).toBe('Bearer 1|abc')
  })

  it('422 vira ValidationError com erros por campo', async () => {
    mockFetch(422, { message: 'Dados inválidos', errors: { email: ['Email já usado'] } })
    const error = await request<never>('/auth/register', { method: 'POST', body: {} }).catch((e: ValidationError) => e)
    expect(error).toBeInstanceOf(ValidationError)
    expect(error.first('email')).toBe('Email já usado')
  })

  it('429 vira RateLimitError com o Retry-After', async () => {
    mockFetch(429, { message: 'Too Many Attempts.' }, { 'Retry-After': '42' })
    const error = await request<never>('/rooms/1/messages', { method: 'POST', body: {} }).catch((e: RateLimitError) => e)
    expect(error).toBeInstanceOf(RateLimitError)
    expect(error.retryAfter).toBe(42)
  })

  it('401 chama o handler de sessão expirada', async () => {
    mockFetch(401, { message: 'Unauthenticated.' })
    const handler = vi.fn()
    setUnauthorizedHandler(handler)
    await expect(request('/me')).rejects.toMatchObject({ status: 401 })
    expect(handler).toHaveBeenCalled()
  })

  it('204 devolve undefined', async () => {
    mockFetch(204)
    await expect(request('/rooms/1/join', { method: 'POST' })).resolves.toBeUndefined()
  })
})
