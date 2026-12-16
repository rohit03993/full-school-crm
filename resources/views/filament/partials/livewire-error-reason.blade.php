<script data-navigate-once>
    function crmLivewireErrorReason(response, body) {
        const status = response && response.status ? response.status : 0

        if (status === 419) {
            return 'This page has expired. Refresh the page, then try again.'
        }

        let text = ''

        if (typeof body === 'string') {
            text = body
        } else if (body && typeof body.message === 'string') {
            text = body.message
        }

        if (text.charAt(0) === '<') {
            text = text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
        }

        text = text.trim()

        if (text.length > 500) {
            text = text.slice(0, 500)
        }

        if (text === '') {
            if (status === 403) {
                return 'You are not allowed to do this.'
            }

            if (status === 404) {
                return 'This record was not found.'
            }

            return 'The server did not say why. Check storage/logs/laravel.log on the school server.'
        }

        return text
    }

    document.addEventListener('livewire:init', () => {
        Livewire.interceptRequest(({ onError, onFailure }) => {
            onError(({ response, body }) => {
                const reason = crmLivewireErrorReason(response, body)
                const notes = window.filamentErrorNotifications

                if (notes && notes['']) {
                    notes[''].isHidden = true
                    notes[''].title = 'Something went wrong'
                    notes[''].body = reason
                }

                if (typeof FilamentNotification !== 'function') {
                    return
                }

                new FilamentNotification()
                    .title('Something went wrong')
                    .body(reason)
                    .danger()
                    .persistent()
                    .send()
            })

            onFailure(() => {
                const notes = window.filamentErrorNotifications

                if (! notes || ! notes['']) {
                    return
                }

                notes[''].title = 'Something went wrong'
                notes[''].body = 'The page could not reach the server. Check the internet connection, then try again.'
            })
        })
    })
</script>
