import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import Composer from './Composer.vue'

describe('Composer', () => {
  it('Enter envia o texto sem espaços nas pontas e limpa o campo', async () => {
    const wrapper = mount(Composer, { props: { roomName: 'geral' } })
    const textarea = wrapper.get('textarea')

    await textarea.setValue('  olá  ')
    await textarea.trigger('keydown', { key: 'Enter' })

    expect(wrapper.emitted('send')).toEqual([['olá']])
    expect((textarea.element as HTMLTextAreaElement).value).toBe('')
  })

  it('Shift+Enter não envia', async () => {
    const wrapper = mount(Composer, { props: { roomName: 'geral' } })
    await wrapper.get('textarea').setValue('linha 1')
    await wrapper.get('textarea').trigger('keydown', { key: 'Enter', shiftKey: true })
    expect(wrapper.emitted('send')).toBeUndefined()
  })

  it('avisa "digitando" ao escrever', async () => {
    const wrapper = mount(Composer, { props: { roomName: 'geral' } })
    await wrapper.get('textarea').setValue('o')
    expect(wrapper.emitted('typing')).toHaveLength(1)
  })
})
