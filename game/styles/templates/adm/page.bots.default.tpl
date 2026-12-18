{block name="content"}

<div class="bg-black w-75 text-white p-3 my-3 mx-auto fs-12">
    <span class="fs-12 text-yellow fw-bold">{$LNG.mu_bots|escape:'html'}</span>

    <div class="form-group d-flex flex-column align-items-start">
        {if allowedTo('ShowBostPage')}
            <a class="d-flex w-100 border border-1 border-secondary my-2 p-2 text-white align-items-center" href="?page=bots&amp;mode=create">
                <img src="./styles/resource/images/admin/arrowright.png" width="16" height="10" class="me-2" alt="">{$LNG.bot_admin_create|escape:'html'}
            </a>
        {/if}

        {if allowedTo('ShowEditbotsPage')}
            <a class="d-flex w-100 border border-1 border-secondary my-2 p-2 text-white align-items-center" href="?page=botsTasks&amp;mode=aiinfo">
                <img src="./styles/resource/images/admin/arrowright.png" width="16" height="10" class="me-2" alt="">{$LNG.bot_admin_overview|escape:'html'}
            </a>
        {/if}
    </div>
</div>

{/block}
