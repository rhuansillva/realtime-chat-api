import { expect, test, type Browser, type Page } from '@playwright/test'

const unique = () => `${Date.now()}${Math.floor(Math.random() * 1000)}`

async function signUp(browser: Browser, name: string): Promise<Page> {
  const page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage()
  await page.goto('/register')
  await page.getByLabel('Nome').fill(name)
  await page.getByLabel('Email').fill(`${name.toLowerCase()}-${unique()}@example.com`)
  await page.getByLabel('Senha').fill('password123')
  await page.getByRole('button', { name: 'Criar conta' }).click()
  await expect(page.getByRole('heading', { name: 'Escolha uma sala para conversar' })).toBeVisible()
  return page
}

test('duas pessoas conversam em tempo real com presença e "digitando"', async ({ browser }) => {
  const ana = await signUp(browser, 'Ana')
  const bia = await signUp(browser, 'Bia')
  const roomName = `produto-${unique()}`

  await ana.getByRole('button', { name: 'Nova sala' }).click()
  await ana.getByLabel('Nome').fill(roomName)
  await ana.getByLabel('Descrição (opcional)').fill('Lançamentos e feedback')
  await ana.getByRole('button', { name: 'Criar sala' }).click()
  await expect(ana.getByRole('heading', { name: `# ${roomName}` })).toBeVisible()

  await bia.goto(ana.url().replace(/^https?:\/\/[^/]+/, ''))
  await expect(bia.getByRole('heading', { name: 'Você ainda não está nesta sala' })).toBeVisible()
  await bia.getByRole('button', { name: 'Entrar na sala' }).click()

  await expect(ana.getByText('2 online', { exact: true })).toBeVisible()

  await bia.getByLabel(`Mensagem para # ${roomName}`).pressSequentially('Oi', { delay: 50 })
  await expect(ana.getByText('Bia está digitando…')).toBeVisible()

  await bia.getByLabel(`Mensagem para # ${roomName}`).press('Enter')
  await expect(ana.getByText('Oi', { exact: true })).toBeVisible()
  await expect(ana.getByText('Bia está digitando…')).toBeHidden()

  await ana.getByLabel(`Mensagem para # ${roomName}`).fill('Bem-vinda! A build nova já está em staging.')
  await ana.getByLabel(`Mensagem para # ${roomName}`).press('Enter')
  await expect(bia.getByText('Bem-vinda! A build nova já está em staging.')).toBeVisible()

  await bia.getByLabel(`Mensagem para # ${roomName}`).pressSequentially('Vou testar agora', { delay: 30 })
  await expect(ana.getByText('Bia está digitando…')).toBeVisible()
  await ana.screenshot({ path: 'test-results/screens/room-desktop.png' })

  await bia.close()
  await expect(ana.getByText('1 online', { exact: true })).toBeVisible({ timeout: 15_000 })
})
