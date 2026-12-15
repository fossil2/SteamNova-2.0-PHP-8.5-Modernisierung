
{* SteamNova - Lagerkapazität / Speicherinformationen *}

{$count = count($productionTable.usedResource)}

<div style="
    background: #101014;
    border: 1px solid #00345c;
    box-shadow: 0 0 10px rgba(0,75,135,0.65);
    padding: 10px;
    color: #d8d8d8;
    box-sizing: border-box;
    width: 100%;
">

    <div style="width: 100%; overflow-x: auto;">

        <table class="table table-dark table-sm fs-12"
               style="width: 100%; margin: 0; border-collapse: collapse;">

            <thead>
                <tr>
                    <th rowspan="2"
                        style="background: #10263b; color: #ffd600; border: 1px solid #00345c; text-align: center; vertical-align: middle;">
                        {$LNG.in_level}
                    </th>

                    {if $count > 1}
                        {foreach $productionTable.usedResource as $resourceID}
                        <th colspan="2"
                            style="background: #10263b; color: #ffd600; border: 1px solid #00345c; text-align: center;">
                            {$LNG.tech.$resourceID}
                        </th>
                        {/foreach}
                    {/if}
                </tr>

                <tr>
                    {foreach $productionTable.usedResource as $resourceID}
                        <th style="background: #0d2033; color: #d8d8d8; border: 1px solid #00345c; text-align: center;">
                            {$LNG.in_storage}
                        </th>

                        <th style="background: #0d2033; color: #d8d8d8; border: 1px solid #00345c; text-align: center;">
                            {$LNG.in_difference}
                        </th>
                    {/foreach}
                </tr>
            </thead>

            <tbody>
                {foreach $productionTable.storage as $elementLevel => $productionData}
                <tr>
                    <td style="border: 1px solid rgba(0,75,135,0.35); color: #ffd600; text-align: center;">
                        <span{if $CurrentLevel == $elementLevel} style="color:#ff4d4d; font-weight:bold;"{/if}>
                            {$elementLevel}
                        </span>
                    </td>

                    {foreach $productionData as $resourceID => $storage}
                        {$storageDiff = $storage - $productionTable.storage.$CurrentLevel.$resourceID}

                        <td style="border: 1px solid rgba(0,75,135,0.35); text-align: right;">
                            <span style="color:{if $storage > 0}#00ff66{elseif $storage < 0}#ff4d4d{else}#d8d8d8{/if};">
                                {$storage|number}
                            </span>
                        </td>

                        <td style="border: 1px solid rgba(0,75,135,0.35); text-align: right;">
                            <span style="color:{if $storageDiff > 0}#00ff66{elseif $storageDiff < 0}#ff4d4d{else}#d8d8d8{/if};">
                                {$storageDiff|number}
                            </span>
                        </td>
                    {/foreach}
                </tr>
                {/foreach}
            </tbody>

        </table>

    </div>
</div>
