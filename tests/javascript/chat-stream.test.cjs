const { test } = require('node:test')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const vm = require('node:vm')

// Exercise the shipped controller without downloading browser dependencies.
const source = fs.readFileSync(`${__dirname}/../../assets/controllers/ai_chat_controller.js`, 'utf8')
const context = { Controller: class {}, marked: { setOptions() {} } }
vm.runInNewContext(source.replace(/^import .*$/gm, '').replace('export default class', 'globalThis.Chat = class'), context)
function chat() {
    const controller = new context.Chat()
    const bubbles = new Map()
    controller.findBubble = id => bubbles.get(id)
    controller.appendBubble = (role, id, content) => {
        const body = { textContent: content }
        const bubble = { dataset: {}, querySelector: () => body, classList: { contains: value => value === role } }
        bubbles.set(id, bubble)
        return bubble
    }
    controller.renderMarkdownInto = (body, raw) => { body.textContent = raw }
    controller.scrollToBottom = () => {}
    controller.setSending = value => { controller.awaitingReply = value }
    return controller
}

test('returning midway restores earlier words from the next snapshot', () => {
    const firstVisit = chat()
    firstVisit.handleMercure({ type: 'snapshot', messageId: 'reply', content: 'Earlier words' })
    const returned = chat()
    returned.handleMercure({ type: 'snapshot', messageId: 'reply', content: 'Earlier words and the continuation' })
    assert.equal(returned.findBubble('reply').dataset.clipboardRawValue, 'Earlier words and the continuation')
    assert.equal(returned.awaitingReply, true)
    returned.handleMercure({ type: 'done', messageId: 'reply', content: 'Earlier words and the continuation.' })
    assert.equal(returned.findBubble('reply').dataset.clipboardRawValue, 'Earlier words and the continuation.')
    assert.equal(returned.awaitingReply, false)
})

test('completion alone restores the full answer when every snapshot was missed', () => {
    const controller = chat()
    controller.handleMercure({ type: 'done', messageId: 'reply', content: '**Complete** answer' })
    assert.equal(controller.findBubble('reply').dataset.clipboardRawValue, '**Complete** answer')
})

test('repeated snapshots replace rather than duplicate text', () => {
    const controller = chat()
    const update = { type: 'snapshot', messageId: 'reply', content: 'Some text' }
    controller.handleMercure(update)
    controller.handleMercure(update)
    assert.equal(controller.findBubble('reply').dataset.clipboardRawValue, 'Some text')
})

test('Turbo-restored history retains raw markdown instead of parsing rendered text', () => {
    const controller = chat()
    const bubble = controller.appendBubble('assistant', 'reply', 'Rendered heading')
    bubble.dataset.clipboardRawValue = '# Heading'
    controller.messagesTarget = { querySelectorAll: () => [bubble] }
    controller.addCopyButton = () => {}
    controller.prepareHistory()
    assert.equal(bubble.querySelector().textContent, '# Heading')
})
