/**
 * Since 3.34.0: the URL a dropped card is moved with. The board prints one data-nowo-task-board-move-url-template
 * (`__TASK__` = the card's data-task-id) instead of a data-move-url per card; a card that still carries data-move-url (a
 * host's card template) keeps it. '' when neither is there.
 */
export function moveUrlOf(card: HTMLElement, board: HTMLElement): string {
    const own = card.dataset.moveUrl ?? '';
    if (own !== '') {
        return own;
    }
    const template = board.dataset.nowoTaskBoardMoveUrlTemplate ?? '';
    const id = card.dataset.taskId ?? '';

    return template === '' || id === '' ? '' : template.split('__TASK__').join(encodeURIComponent(id));
}
