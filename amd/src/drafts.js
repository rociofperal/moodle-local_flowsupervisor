// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * AI reply drafts of the tutor: asks for the draft, lets the tutor edit it and sends it only when
 * the tutor presses Send. Before the first draft the tutor accepts the AI policy of the site.
 *
 * @module     local_flowsupervisor/drafts
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';

let policyAccepted = false;

/**
 * Whether the user has accepted the AI policy; if not, shows it and waits for the answer.
 *
 * @param {Number} userId
 * @param {Number} contextId
 * @return {Promise<Boolean>}
 */
const ensurePolicy = async(userId, contextId) => {
    if (policyAccepted) {
        return true;
    }
    const estado = await Ajax.call([{methodname: 'core_ai_get_policy_status', args: {userid: userId}}])[0];
    if (estado.status) {
        policyAccepted = true;
        return true;
    }
    const modal = await ModalSaveCancel.create({
        title: getString('ai:policytitle', 'local_flowsupervisor'),
        body: getString('userpolicy', 'core_ai'),
        buttons: {save: getString('ai:accept', 'local_flowsupervisor')},
        large: true,
        removeOnClose: true,
    });
    return new Promise((resolve, reject) => {
        let aceptando = false;
        modal.getRoot().on(ModalEvents.save, () => {
            // The window closes at once; the answer waits until Moodle has stored the acceptance.
            aceptando = true;
            Ajax.call([{methodname: 'core_ai_set_policy_status', args: {contextid: contextId}}])[0]
                .then(() => {
                    policyAccepted = true;
                    resolve(true);
                    return true;
                })
                .catch(reject);
        });
        modal.getRoot().on(ModalEvents.hidden, () => {
            if (!aceptando) {
                resolve(false);
            }
        });
        modal.show();
    });
};

/**
 * Opens the window of one draft.
 *
 * @param {HTMLElement} boton The button pressed.
 * @return {Promise<void>}
 */
const openDraft = async(boton) => {
    const modal = await ModalSaveCancel.create({
        title: getString('ai:modaltitle', 'local_flowsupervisor'),
        body: getString('ai:generating', 'local_flowsupervisor'),
        buttons: {save: getString('ai:send', 'local_flowsupervisor')},
        large: true,
        removeOnClose: true,
    });
    modal.setButtonDisabled('save', true);
    modal.show();

    let borrador;
    try {
        borrador = await Ajax.call([{
            methodname: 'local_flowsupervisor_draft_generate',
            args: {
                kind: boton.dataset.kind,
                itemid: Number(boton.dataset.itemid),
                courseid: Number(boton.dataset.courseid || 0),
            },
        }])[0];
    } catch (error) {
        modal.destroy();
        Notification.exception(error);
        return;
    }
    const {html, js} = await Templates.renderForPromise('local_flowsupervisor/draft', {text: borrador.text});
    await modal.setBody(html);
    Templates.runTemplateJS(js);
    modal.setButtonDisabled('save', false);

    modal.getRoot().on(ModalEvents.save, async(e) => {
        e.preventDefault();
        const texto = modal.getRoot()[0].querySelector('[data-region="local-flowsupervisor-draft-text"]').value;
        modal.setButtonDisabled('save', true);
        try {
            const r = await Ajax.call([{
                methodname: 'local_flowsupervisor_draft_send',
                args: {draftid: borrador.draftid, text: texto},
            }])[0];
            modal.destroy();
            addToast(await getString('ai:sent', 'local_flowsupervisor'));
            const enlace = document.createElement('a');
            enlace.href = r.url;
            enlace.className = 'sfv-button sfv-button-small';
            enlace.textContent = await getString('ai:sent', 'local_flowsupervisor');
            boton.replaceWith(enlace);
        } catch (error) {
            modal.setButtonDisabled('save', false);
            Notification.exception(error);
        }
    });
};

/**
 * Listens to the "Propose a reply" buttons of the page.
 *
 * @param {Number} userId
 * @param {Number} contextId Context where the policy is accepted.
 */
export const init = (userId, contextId) => {
    document.addEventListener('click', async(e) => {
        const boton = e.target.closest('[data-flowsupervisor-draft]');
        if (!boton) {
            return;
        }
        e.preventDefault();
        try {
            if (await ensurePolicy(userId, contextId)) {
                await openDraft(boton);
            }
        } catch (error) {
            Notification.exception(error);
        }
    });
};
